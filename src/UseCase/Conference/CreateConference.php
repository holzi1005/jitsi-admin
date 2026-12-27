<?php

namespace App\UseCase\Conference;

use App\Entity\Rooms;
use App\Entity\User;
use App\Service\RoomGeneratorService;
use App\Service\SchedulingService;
use App\Service\UserService;
use Doctrine\ORM\EntityManagerInterface;

class CreateConference
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RoomGeneratorService   $roomGeneratorService,
        private readonly SchedulingService      $schedulingService,
        private readonly UserService            $userService,
        private readonly ConferenceRules        $rules,
    ) {
    }

    /**
     * Creates a conference with the same defaults as the web interface.
     */
    public function execute(User $actor, ConferenceData $data): Rooms
    {
        $organizer = $data->organizer ?? $actor;
        if ($organizer !== $actor && !$organizer->getDeputy()->contains($actor)) {
            throw new ConferenceException(ConferenceError::NotADeputy);
        }

        $server = $this->rules->getServer($actor, $data->serverId);
        $this->rules->assertNotInPast($data->start, $data->durationMinutes);
        if ($data->timeZone !== null) {
            $this->rules->assertTimeZoneMayBeSet();
        }
        if ($data->lobby !== null) {
            $this->rules->assertLobbyMayBeSet();
        }

        $room = $this->roomGeneratorService->createRoom($actor, $server);
        $room->setPersistantRoom(false);
        $room->setName($data->name);
        $room->setDuration($data->durationMinutes);
        $room->setModerator($organizer);
        if ($data->timeZone !== null) {
            $room->setTimeZone($data->timeZone);
        }
        $room->setStart($this->rules->toWallClock($data->start, $room->getTimeZone()));
        if ($data->agenda !== null && $data->agenda !== '') {
            $room->setAgenda($data->agenda);
        }
        if ($data->lobby !== null) {
            $room->setLobby($data->lobby);
        }

        return $this->save($room);
    }

    /**
     * Stores a new conference that is already filled in, e.g. by the form of the web interface, and invites the organizer.
     */
    public function save(Rooms $room): Rooms
    {
        $room = $this->rules->complete($room);

        $this->em->persist($room);
        $this->em->flush();
        $this->schedulingService->createScheduling($room);

        $this->roomGeneratorService->addUserToRoom($room->getModerator(), $room, true);
        $this->userService->addUser($room->getModerator(), $room);

        return $room;
    }
}
