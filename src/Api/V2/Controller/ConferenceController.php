<?php

namespace App\Api\V2\Controller;

use App\Api\V2\Dto\ConferenceList;
use App\Api\V2\Dto\ConferenceListQuery;
use App\Api\V2\Dto\ConferenceView;
use App\Api\V2\Dto\CreateConferenceInput;
use App\Api\V2\Dto\Rfc3339;
use App\Api\V2\Dto\UpdateConferenceInput;
use App\Api\V2\Mapper\ApiMapper;
use App\Api\V2\Problem\ApiProblemException;
use App\Api\V2\Problem\ProblemCode;
use App\Api\V2\Security\ApiScope;
use App\Api\V2\Security\ConferenceVoter;
use App\Api\V2\Security\RequiresScope;
use App\Api\V2\Service\ApiLogListener;
use App\Api\V2\Service\ConferenceFinder;
use App\Api\V2\Service\ConferenceLister;
use App\Api\V2\Service\ConferenceLock;
use App\Api\V2\Service\IdempotentCreation;
use App\Entity\Rooms;
use App\Entity\User;
use App\UseCase\Conference\ConferenceChanges;
use App\UseCase\Conference\ConferenceData;
use App\UseCase\Conference\ConferenceError;
use App\UseCase\Conference\ConferenceException;
use App\UseCase\Conference\CreateConference;
use App\UseCase\Conference\DeleteConference;
use App\UseCase\Conference\UpdateConference;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Conferences')]
class ConferenceController extends ApiController
{
    public function __construct(
        private readonly ApiMapper        $mapper,
        private readonly ConferenceFinder $finder,
        private readonly ConferenceLock   $lock,
    ) {
    }

    #[Route(path: '/api/v2/conferences', name: 'api_v2_conferences', options: ['i18n' => false], methods: ['GET'])]
    #[RequiresScope(ApiScope::CONFERENCES_READ)]
    #[OA\Get(
        description: 'Without a period: from now on, 90 days. A period may span 366 days at most and contains every conference that overlaps it.',
        summary: 'Conferences of the user'
    )]
    #[OA\Response(response: 200, description: 'One page', content: new Model(type: ConferenceList::class))]
    public function list(
        ConferenceLister     $lister,
        #[MapQueryString(serializationContext: ['allow_extra_attributes' => false], validationFailedStatusCode: 422)]
        ConferenceListQuery  $query = new ConferenceListQuery(),
    ): JsonResponse {
        return $this->respond($lister->list($this->getApiUser(), $query));
    }

    #[Route(path: '/api/v2/conferences/{id}', name: 'api_v2_conference', requirements: ['id' => self::ID], options: ['i18n' => false], methods: ['GET'])]
    #[RequiresScope(ApiScope::CONFERENCES_READ)]
    #[OA\Get(summary: 'One conference')]
    #[OA\Response(
        response: 200,
        description: 'Conference',
        headers: [new OA\Header(header: 'ETag', description: 'State of the conference for If-Match', schema: new OA\Schema(type: 'string'))],
        content: new Model(type: ConferenceView::class)
    )]
    public function show(string $id): JsonResponse
    {
        return $this->respondWithConference($this->finder->get($id));
    }

    #[Route(path: '/api/v2/conferences', name: 'api_v2_conference_create', options: ['i18n' => false], methods: ['POST'])]
    #[RequiresScope(ApiScope::CONFERENCES_WRITE)]
    #[OA\Post(
        description: 'Sends the same invitation to the organizer as the web interface.',
        summary: 'Create a conference'
    )]
    #[OA\Parameter(
        name: 'Idempotency-Key',
        description: 'Repeating a call with the same key within 24 hours returns the first conference instead of creating another one.',
        in: 'header',
        schema: new OA\Schema(type: 'string', maxLength: 255)
    )]
    #[OA\Response(
        response: 201,
        description: 'Conference',
        headers: [
            new OA\Header(header: 'Location', description: 'Address of the conference', schema: new OA\Schema(type: 'string')),
            new OA\Header(header: 'ETag', description: 'State of the conference for If-Match', schema: new OA\Schema(type: 'string')),
            new OA\Header(header: 'Idempotency-Replayed', description: '"true" if an earlier call has created the conference', schema: new OA\Schema(type: 'string')),
        ],
        content: new Model(type: ConferenceView::class)
    )]
    #[OA\Response(response: 409, ref: '#/components/responses/Conflict')]
    public function create(
        Request               $request,
        CreateConference      $createConference,
        IdempotentCreation    $idempotentCreation,
        #[MapRequestPayload(acceptFormat: 'json', serializationContext: ['allow_extra_attributes' => false])]
        CreateConferenceInput $input,
    ): JsonResponse {
        $user = $this->getApiUser();
        if ($input->onBehalfOf !== null) {
            $request->attributes->set(ApiLogListener::ON_BEHALF_OF, $input->onBehalfOf);
        }

        $create = fn(): Rooms => $createConference->execute($user, new ConferenceData(
            name: trim($input->name),
            start: Rfc3339::parse($input->start) ?? throw new \LogicException('The start has not been validated.'),
            durationMinutes: $input->durationMinutes,
            serverId: $input->serverId,
            timeZone: $input->timeZone,
            agenda: $input->agenda,
            lobby: $input->lobby,
            organizer: $this->findOrganizer($user, $input->onBehalfOf),
        ));

        $key     = $request->headers->get('Idempotency-Key');
        $headers = [];
        if ($key === null) {
            $room = $create();
        } else {
            [$room, $isReplay] = $idempotentCreation->run($user, $key, (string)json_encode($input), $create);
            // The user may have lost access to the conference since the first call
            $this->finder->get((string)$room->getUidReal());
            $headers = $isReplay ? ['Idempotency-Replayed' => 'true'] : [];
        }

        $request->attributes->set(ApiLogListener::CREATED, $room->getUidReal());
        $headers['Location'] = $this->generateUrl('api_v2_conference', ['id' => $room->getUidReal()]);

        return $this->respondWithConference($room, Response::HTTP_CREATED, $headers);
    }

    #[Route(path: '/api/v2/conferences/{id}', name: 'api_v2_conference_update', requirements: ['id' => self::ID], options: ['i18n' => false], methods: ['PATCH'])]
    #[RequiresScope(ApiScope::CONFERENCES_WRITE)]
    #[OA\Patch(
        description: 'Participants are notified like after a change in the web interface. A call that changes nothing notifies nobody.',
        summary: 'Change or move a conference'
    )]
    #[OA\Parameter(name: 'If-Match', description: 'ETag the change is based on', in: 'header', schema: new OA\Schema(type: 'string'))]
    #[OA\Response(
        response: 200,
        description: 'Conference',
        headers: [new OA\Header(header: 'ETag', description: 'New state of the conference', schema: new OA\Schema(type: 'string'))],
        content: new Model(type: ConferenceView::class)
    )]
    #[OA\Response(response: 409, ref: '#/components/responses/Conflict')]
    #[OA\Response(response: 412, ref: '#/components/responses/PreconditionFailed')]
    public function update(
        string                $id,
        Request               $request,
        UpdateConference      $updateConference,
        #[MapRequestPayload(acceptFormat: 'json', serializationContext: ['allow_extra_attributes' => false])]
        UpdateConferenceInput $input,
    ): JsonResponse {
        return $this->lock->run($id, function () use ($id, $request, $updateConference, $input): JsonResponse {
            $room = $this->finder->getForChange($id, ConferenceVoter::EDIT);
            $this->logDeputy($request, $room);
            $this->checkPrecondition($request, $room);

            $room = $updateConference->execute($this->getApiUser(), $room, new ConferenceChanges(
                name: $input->name !== null ? trim($input->name) : null,
                start: $input->start !== null ? Rfc3339::parse($input->start) : null,
                durationMinutes: $input->durationMinutes,
                serverId: $input->serverId,
                timeZone: $input->timeZone,
                agenda: $input->agenda,
                lobby: $input->lobby,
            ));

            return $this->respondWithConference($room);
        });
    }

    #[Route(path: '/api/v2/conferences/{id}', name: 'api_v2_conference_delete', requirements: ['id' => self::ID], options: ['i18n' => false], methods: ['DELETE'])]
    #[RequiresScope(ApiScope::CONFERENCES_WRITE)]
    #[OA\Delete(description: 'All participants receive a cancellation. This cannot be undone.', summary: 'Delete a conference')]
    #[OA\Parameter(name: 'If-Match', description: 'ETag the decision is based on', in: 'header', schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 204, description: 'Deleted')]
    #[OA\Response(response: 409, ref: '#/components/responses/Conflict')]
    #[OA\Response(response: 412, ref: '#/components/responses/PreconditionFailed')]
    public function delete(string $id, Request $request, DeleteConference $deleteConference): Response
    {
        return $this->lock->run($id, function () use ($id, $request, $deleteConference): Response {
            $room = $this->finder->getForChange($id, ConferenceVoter::DELETE);
            $this->logDeputy($request, $room);
            $this->checkPrecondition($request, $room);
            $deleteConference->execute($this->getApiUser(), $room);

            return new Response(null, Response::HTTP_NO_CONTENT);
        });
    }

    /**
     * @param array<string, string> $headers
     */
    private function respondWithConference(Rooms $room, int $status = Response::HTTP_OK, array $headers = []): JsonResponse
    {
        return $this->respond($this->mapper->conference($room), $status, ['ETag' => $this->mapper->etag($room)] + $headers);
    }

    /**
     * An unknown person and one who has not named the user as deputy lead to the same error.
     */
    private function findOrganizer(User $user, ?string $apiId): ?User
    {
        if ($apiId === null || $apiId === $user->getApiId()) {
            return null;
        }
        foreach ($user->getManagers() as $manager) {
            if ($manager->getApiId() === $apiId) {
                return $manager;
            }
        }

        throw new ConferenceException(ConferenceError::NotADeputy);
    }

    private function checkPrecondition(Request $request, Rooms $room): void
    {
        $expected = $request->headers->get('If-Match');
        if ($expected === null || trim($expected) === '*') {
            return;
        }
        if (!in_array($this->mapper->etag($room), array_map('trim', explode(',', $expected)), true)) {
            throw new ApiProblemException(
                Response::HTTP_PRECONDITION_FAILED,
                ProblemCode::PRECONDITION_FAILED,
                'The conference was changed in the meantime. Read it again.'
            );
        }
    }
}
