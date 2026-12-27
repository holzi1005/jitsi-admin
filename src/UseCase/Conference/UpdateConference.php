<?php

namespace App\UseCase\Conference;

use App\Entity\Rooms;
use App\Entity\User;
use App\Service\NewRoomService;
use App\Service\SchedulingService;
use App\Service\UserService;
use App\Service\Webhook\RoomStatusFrontendService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class UpdateConference
{
    public function __construct(
        private readonly EntityManagerInterface    $em,
        private readonly NewRoomService            $newRoomService,
        private readonly SchedulingService         $schedulingService,
        private readonly UserService               $userService,
        private readonly RoomStatusFrontendService $roomStatusFrontendService,
        private readonly TranslatorInterface       $translator,
        private readonly ConferenceRules           $rules,
    ) {
    }

    /**
     * Applies the changes. If nothing changes, nobody is notified.
     */
    public function execute(User $actor, Rooms $room, ConferenceChanges $changes): Rooms
    {
        $this->rules->assertMayOrganize($actor, $room);

        $name     = $changes->name !== null && $changes->name !== $room->getName() ? $changes->name : null;
        $agenda   = $changes->agenda !== null && $changes->agenda !== (string)$room->getAgenda() ? $changes->agenda : null;
        $lobby    = $changes->lobby !== null && $changes->lobby !== (bool)$room->getLobby() ? $changes->lobby : null;
        $duration = $changes->durationMinutes !== null && (float)$changes->durationMinutes !== $room->getDuration() ? $changes->durationMinutes : null;
        $timeZone = $changes->timeZone !== null && $changes->timeZone !== $room->getTimeZone() ? $changes->timeZone : null;
        $serverId = $changes->serverId !== null && $changes->serverId !== $room->getServer()->getId() ? $changes->serverId : null;
        $start    = $changes->start !== null && $changes->start->getTimestamp() !== $room->getStartUtc()?->getTimestamp() ? $changes->start : null;

        if (array_all([$name, $agenda, $lobby, $duration, $timeZone, $serverId, $start], static fn(mixed $value): bool => $value === null)) {
            return $room;
        }

        // Everything is checked before the entity is touched
        if (($name !== null || $agenda !== null) && $room->getStartUtc() !== null && $room->getStartUtc()->getTimestamp() <= time()) {
            throw new ConferenceException(ConferenceError::Started);
        }
        if ($timeZone !== null) {
            $this->rules->assertTimeZoneMayBeSet();
        }
        if ($lobby !== null) {
            $this->rules->assertLobbyMayBeSet();
        }
        $server = $serverId !== null ? $this->rules->getServer($actor, $serverId) : null;
        if ($server !== null) {
            $this->assertNobodyInside($room);
        }
        $pointInTime = $start ?? $room->getStartUtc();
        if ($pointInTime !== null) {
            $this->rules->assertNotInPast($pointInTime, $duration ?? (float)$room->getDuration());
        }

        $before = clone $room;
        $room->setSequence((int)$room->getSequence() + 1);
        if ($name !== null) {
            $room->setName($name);
        }
        if ($agenda !== null) {
            $room->setAgenda($agenda === '' ? null : $agenda);
        }
        if ($lobby !== null) {
            $room->setLobby($lobby);
        }
        if ($duration !== null) {
            $room->setDuration($duration);
        }
        if ($server !== null) {
            $room->setServer($server);
        }
        if ($timeZone !== null) {
            $room->setTimeZone($timeZone);
        }
        if (($start !== null || $timeZone !== null) && $pointInTime !== null) {
            $room->setStart($this->rules->toWallClock($pointInTime, $room->getTimeZone()));
        }

        try {
            return $this->save($actor, $before, $room);
        } catch (ConferenceException $e) {
            $this->em->refresh($room);
            throw $e;
        }
    }

    /**
     * Stores a changed conference, e.g. from the form of the web interface, and notifies the participants.
     *
     * @param Rooms $before copy of the conference from before the change
     */
    public function save(User $actor, Rooms $before, Rooms $room): Rooms
    {
        if ($room->getServer() !== $before->getServer()) {
            $this->assertNobodyInside($room);
        }
        $room = $this->rules->complete($room);

        $this->em->persist($room);
        $this->em->flush();
        $this->schedulingService->createScheduling($room);

        if ($this->newRoomService->roomChanged($before, $room)) {
            foreach ($room->getUser() as $user) {
                $this->userService->editRoom($user, $room);
            }
        }
        $this->newRoomService->writeLogInDatabase(roomold: $before, room: $room, myUser: $actor);

        return $room;
    }

    private function assertNobodyInside(Rooms $room): void
    {
        if (count($this->roomStatusFrontendService->numberOfOccupants($room)) > 0) {
            throw new ConferenceException(
                ConferenceError::Running,
                [$this->translator->trans('Die Konferenz kann während einer laufenden Sitzung nicht geändert werden')]
            );
        }
    }
}
