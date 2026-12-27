<?php

namespace App\UseCase\Conference;

use App\Entity\Rooms;
use App\Entity\User;
use App\Service\RepeaterService;
use App\Service\RoomAddService;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class AddParticipants
{
    public function __construct(
        private readonly RoomAddService      $roomAddService,
        private readonly RepeaterService     $repeaterService,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface     $logger,
        private readonly ConferenceRules     $rules,
    ) {
    }

    /**
     * @param list<string> $identifiers e-mail addresses or usernames
     * @return list<AddParticipantResult> one result for every identifier, in the same order
     */
    public function execute(User $actor, Rooms $room, array $identifiers): array
    {
        $this->rules->assertMayOrganize($actor, $room);

        $results = [];
        $users   = [];
        foreach ($identifiers as $identifier) {
            $result    = $this->add($actor, $room, $identifier);
            $results[] = $result;
            if ($result->user !== null && $result->status !== AddParticipantStatus::Failed) {
                $users[] = $result->user;
            }
        }

        if ($room->getRepeater()) {
            // Until here the users are only part of the prototype of the series
            $this->repeaterService->addUserRepeat($room->getRepeater());
            try {
                $this->repeaterService->sendEMail(
                    $room->getRepeater(),
                    'email/repeaterNew.html.twig',
                    $this->translator->trans('Eine neue Serienvideokonferenz wurde erstellt'),
                    ['room' => $room->getRepeater()->getPrototyp()],
                    'REQUEST',
                    $users
                );
            } catch (\Exception $e) {
                $this->logger->error($e->getMessage());
            }
        }

        return $results;
    }

    private function add(User $actor, Rooms $room, string $identifier): AddParticipantResult
    {
        $known = $room->getRepeater()
            ? $room->getRepeater()->getPrototyp()->getPrototypeUsers()->toArray()
            : $room->getUser()->toArray();

        try {
            $user = $this->roomAddService->createSingleParticipantAndAddtoRoom($identifier, $actor, $room);
        } catch (\Exception $e) {
            $this->logger->error('A participant could not be added', ['exception' => $e::class, 'room' => $room->getId()]);
            return new AddParticipantResult($identifier, AddParticipantStatus::Failed);
        }

        if ($user === null) {
            return new AddParticipantResult($identifier, AddParticipantStatus::Rejected);
        }

        return new AddParticipantResult(
            $identifier,
            in_array($user, $known, true) ? AddParticipantStatus::AlreadyParticipant : AddParticipantStatus::Invited,
            $user
        );
    }
}
