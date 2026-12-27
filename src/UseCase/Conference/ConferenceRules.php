<?php

namespace App\UseCase\Conference;

use App\Entity\Rooms;
use App\Entity\Server;
use App\Entity\Tag;
use App\Entity\User;
use App\Service\RoomCheckService;
use App\Service\ServerUserManagment;
use App\Service\Theme\ThemeService;
use App\Util\InputSettings;
use App\UtilsHelper;

/**
 * Rules shared by creating and changing a conference.
 */
class ConferenceRules
{
    public function __construct(
        private readonly ServerUserManagment $serverUserManagment,
        private readonly RoomCheckService    $roomCheckService,
        private readonly ThemeService        $themeService,
    ) {
    }

    public function assertMayOrganize(User $actor, Rooms $room): void
    {
        if (!UtilsHelper::isAllowedToOrganizeRoom($actor, $room)) {
            throw new ConferenceException(ConferenceError::NotAllowed);
        }
    }

    /**
     * A server of somebody else and a server that does not exist lead to the same error.
     */
    public function getServer(User $actor, int $serverId): Server
    {
        foreach ($this->serverUserManagment->getServersFromUser($actor) as $server) {
            if ($server->getId() === $serverId) {
                return $server;
            }
        }

        throw new ConferenceException(ConferenceError::ServerNotAvailable);
    }

    public function assertTimeZoneMayBeSet(): void
    {
        if ($this->themeService->getApplicationProperties('allowTimeZoneSwitch') != 1) {
            throw new ConferenceException(ConferenceError::TimeZoneNotAllowed);
        }
    }

    public function assertLobbyMayBeSet(): void
    {
        if ($this->themeService->getApplicationProperties(InputSettings::ALLOW_LOBBY) != 1) {
            throw new ConferenceException(ConferenceError::LobbyNotAvailable);
        }
    }

    public function assertNotInPast(\DateTimeImmutable $start, float $durationMinutes): void
    {
        if ($start->getTimestamp() + (int)($durationMinutes * 60) < time()) {
            throw new ConferenceException(ConferenceError::InPast);
        }
    }

    /**
     * The database keeps the wall clock time of the conference time zone, not the point in time.
     */
    public function toWallClock(\DateTimeImmutable $pointInTime, ?string $timeZone): \DateTimeImmutable
    {
        return $pointInTime->setTimezone(new \DateTimeZone($timeZone ?: date_default_timezone_get()));
    }

    /**
     * Checks the conference and completes everything that follows from its values.
     */
    public function complete(Rooms $room): Rooms
    {
        $error = [];
        $room  = $this->roomCheckService->checkRoom($room, $error);
        if (count($error) > 0) {
            throw new ConferenceException(ConferenceError::Invalid, $error);
        }

        if ($room->getPersistantRoom()) {
            $room->setStart(null);
            $room->setEnddate(null);
        }

        if (!in_array($room->getTag(), $room->getServer()->getTag()->toArray())) {
            $room->setTag(null);
        }
        if ($room->getServer()->getTag()->count() === 1) {
            $tag = $room->getServer()->getTag()->first();
            if ($tag instanceof Tag) {
                $room->setTag($tag);
            }
        }

        return $room;
    }
}
