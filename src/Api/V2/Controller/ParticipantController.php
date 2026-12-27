<?php

namespace App\Api\V2\Controller;

use App\Api\V2\Dto\AddParticipantsInput;
use App\Api\V2\Dto\InvitationResult;
use App\Api\V2\Dto\InvitationResultList;
use App\Api\V2\Dto\ParticipantList;
use App\Api\V2\Dto\ParticipantView;
use App\Api\V2\Dto\UpdateParticipantInput;
use App\Api\V2\Mapper\ApiMapper;
use App\Api\V2\Security\ApiRateLimiter;
use App\Api\V2\Security\ApiScope;
use App\Api\V2\Security\ConferenceVoter;
use App\Api\V2\Security\RequiresScope;
use App\Api\V2\Service\ConferenceFinder;
use App\Api\V2\Service\ConferenceLock;
use App\Entity\Rooms;
use App\Entity\User;
use App\Repository\RoomsUserRepository;
use App\UseCase\Conference\AddParticipantResult;
use App\UseCase\Conference\AddParticipants;
use App\UseCase\Conference\ConferenceError;
use App\UseCase\Conference\ConferenceException;
use App\UseCase\Conference\RemoveParticipant;
use App\UseCase\Conference\SetParticipantRole;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Participants')]
class ParticipantController extends ApiController
{
    public function __construct(
        private readonly ApiMapper           $mapper,
        private readonly ConferenceFinder    $finder,
        private readonly ConferenceLock      $lock,
        private readonly RoomsUserRepository $roomsUserRepository,
    ) {
    }

    #[Route(
        path: '/api/v2/conferences/{id}/participants',
        name: 'api_v2_participants',
        requirements: ['id' => self::ID],
        options: ['i18n' => false],
        methods: ['GET']
    )]
    #[RequiresScope(ApiScope::PARTICIPANTS_READ)]
    #[OA\Get(summary: 'Participants of a conference')]
    #[OA\Response(response: 200, description: 'Participants', content: new Model(type: ParticipantList::class))]
    public function list(string $id): JsonResponse
    {
        $room        = $this->finder->get($id, ConferenceVoter::VIEW_PARTICIPANTS);
        $permissions = [];
        foreach ($this->roomsUserRepository->findBy(['room' => $room]) as $permission) {
            $permissions[(int)$permission->getUser()?->getId()] = $permission;
        }

        $participants = [];
        foreach ($room->getUser() as $participant) {
            $participants[] = $this->mapper->participant($room, $participant, $permissions[(int)$participant->getId()] ?? null, $this->getApiUser());
        }

        return $this->respond(new ParticipantList($participants));
    }

    #[Route(
        path: '/api/v2/conferences/{id}/participants',
        name: 'api_v2_participants_add',
        requirements: ['id' => self::ID],
        options: ['i18n' => false],
        methods: ['POST']
    )]
    #[RequiresScope(ApiScope::PARTICIPANTS_WRITE)]
    #[OA\Post(
        description: 'New participants receive an invitation by e-mail, those who already take part do not.',
        summary: 'Invite up to 50 people'
    )]
    #[OA\Response(response: 200, description: 'One result per address', content: new Model(type: InvitationResultList::class))]
    #[OA\Response(response: 409, ref: '#/components/responses/Conflict')]
    public function add(
        string               $id,
        Request              $request,
        AddParticipants      $addParticipants,
        ApiRateLimiter       $rateLimiter,
        #[MapRequestPayload(acceptFormat: 'json', serializationContext: ['allow_extra_attributes' => false])]
        AddParticipantsInput $input,
    ): JsonResponse {
        return $this->lock->run($id, function () use ($id, $request, $addParticipants, $rateLimiter, $input): JsonResponse {
            $room = $this->finder->getForChange($id, ConferenceVoter::MANAGE_PARTICIPANTS);
            $this->logDeputy($request, $room);

            $emails = [];
            foreach ($input->emails as $email) {
                $emails[mb_strtolower($email)] ??= $email;
            }
            $known = array_map(static fn(User $user): string => mb_strtolower((string)$user->getEmail()), $room->getUser()->toArray());
            $rateLimiter->consumeInvitations(count(array_diff(array_map(strval(...), array_keys($emails)), $known)));

            $results = $addParticipants->execute($this->getApiUser(), $room, array_values($emails));

            return $this->respond(new InvitationResultList(array_map(
                static fn(AddParticipantResult $result): InvitationResult => new InvitationResult(
                    $result->identifier,
                    $result->status,
                    $result->user?->getApiId()
                ),
                $results
            )));
        });
    }

    #[Route(
        path: '/api/v2/conferences/{id}/participants/{participantId}',
        name: 'api_v2_participant_update',
        requirements: ['id' => self::ID, 'participantId' => self::ID],
        options: ['i18n' => false],
        methods: ['PATCH']
    )]
    #[RequiresScope(ApiScope::PARTICIPANTS_WRITE)]
    #[OA\Patch(description: 'The values are targets: repeating the call changes nothing.', summary: 'Set the roles of a participant')]
    #[OA\Response(response: 200, description: 'Participant', content: new Model(type: ParticipantView::class))]
    #[OA\Response(response: 409, ref: '#/components/responses/Conflict')]
    public function update(
        string                 $id,
        string                 $participantId,
        Request                $request,
        SetParticipantRole     $setParticipantRole,
        #[MapRequestPayload(acceptFormat: 'json', serializationContext: ['allow_extra_attributes' => false])]
        UpdateParticipantInput $input,
    ): JsonResponse {
        return $this->lock->run($id, function () use ($id, $participantId, $request, $setParticipantRole, $input): JsonResponse {
            $room = $this->finder->getForChange($id, ConferenceVoter::MANAGE_PARTICIPANTS);
            $this->logDeputy($request, $room);
            $participant = $this->findParticipant($room, $participantId);
            $setParticipantRole->execute($this->getApiUser(), $room, $participant, $input->moderator, $input->lobbyModerator);

            $permission = $this->roomsUserRepository->findOneBy(['room' => $room, 'user' => $participant]);

            return $this->respond($this->mapper->participant($room, $participant, $permission, $this->getApiUser()));
        });
    }

    #[Route(
        path: '/api/v2/conferences/{id}/participants/{participantId}',
        name: 'api_v2_participant_remove',
        requirements: ['id' => self::ID, 'participantId' => self::ID],
        options: ['i18n' => false],
        methods: ['DELETE']
    )]
    #[RequiresScope(ApiScope::PARTICIPANTS_WRITE)]
    #[OA\Delete(description: 'The person receives a cancellation. Participants may remove themselves.', summary: 'Remove a participant')]
    #[OA\Response(response: 204, description: 'Removed')]
    #[OA\Response(response: 409, ref: '#/components/responses/Conflict')]
    public function remove(string $id, string $participantId, Request $request, RemoveParticipant $removeParticipant): Response
    {
        return $this->lock->run($id, function () use ($id, $participantId, $request, $removeParticipant): Response {
            $isSelf = $participantId === $this->getApiUser()->getApiId();
            $room   = $this->finder->getForChange($id, $isSelf ? ConferenceVoter::VIEW : ConferenceVoter::MANAGE_PARTICIPANTS);
            if (!$isSelf) {
                $this->logDeputy($request, $room);
            }
            $removeParticipant->execute($this->getApiUser(), $room, $this->findParticipant($room, $participantId));

            return new Response(null, Response::HTTP_NO_CONTENT);
        });
    }

    private function findParticipant(Rooms $room, string $apiId): User
    {
        foreach ($room->getUser() as $user) {
            if ($user->getApiId() === $apiId) {
                return $user;
            }
        }

        throw new ConferenceException(ConferenceError::NotAParticipant);
    }
}
