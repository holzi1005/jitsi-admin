<?php

namespace App\UseCase\Conference;

use App\Entity\Rooms;
use App\Entity\User;
use App\Service\RoomAddService;

class RemoveParticipant
{
    public function __construct(
        private readonly RoomAddService  $roomAddService,
        private readonly ConferenceRules $rules,
    ) {
    }

    /**
     * Participants may remove themselves, everybody else has to be allowed to organize the conference.
     */
    public function execute(User $actor, Rooms $room, User $participant): void
    {
        if ($participant !== $actor) {
            $this->rules->assertMayOrganize($actor, $room);
        }
        if (!$room->getUser()->contains($participant)) {
            throw new ConferenceException(ConferenceError::NotAParticipant);
        }
        if ($participant === $room->getModerator()) {
            throw new ConferenceException(ConferenceError::OrganizerImmutable);
        }

        $this->roomAddService->removeUserFromRoom($participant, $room);
    }
}
