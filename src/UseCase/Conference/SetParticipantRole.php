<?php

namespace App\UseCase\Conference;

use App\Entity\Rooms;
use App\Entity\User;
use App\Service\PermissionChangeService;

class SetParticipantRole
{
    public function __construct(
        private readonly PermissionChangeService $permissionChangeService,
        private readonly ConferenceRules         $rules,
    ) {
    }

    /**
     * Sets the roles to the given values, null leaves a role as it is. Repeating the call changes nothing.
     */
    public function execute(User $actor, Rooms $room, User $participant, ?bool $moderator, ?bool $lobbyModerator): void
    {
        $this->rules->assertMayOrganize($actor, $room);
        if (!$room->getUser()->contains($participant)) {
            throw new ConferenceException(ConferenceError::NotAParticipant);
        }
        if ($participant === $room->getModerator()) {
            throw new ConferenceException(ConferenceError::OrganizerImmutable);
        }
        if (($moderator || $lobbyModerator) && !$this->permissionChangeService->mayBePromoted($participant)) {
            throw new ConferenceException(ConferenceError::RoleLocked);
        }

        if ($moderator !== null) {
            $this->permissionChangeService->setModerator($actor, $participant, $room, $moderator);
        }
        if ($lobbyModerator !== null) {
            $this->permissionChangeService->setLobbyModerator($actor, $participant, $room, $lobbyModerator);
        }
    }
}
