<?php

namespace App\Api\V2\Dto;

use App\Entity\Rooms;

enum ConferenceType: string
{
    case Meeting    = 'meeting';
    /** One date of a series */
    case Series     = 'series';
    /** Permanent room without a date */
    case Persistent = 'persistent';
    /** The participants still vote on the date */
    case Poll       = 'poll';

    public static function fromRoom(Rooms $room): self
    {
        return match (true) {
            (bool)$room->getScheduleMeeting()                                         => self::Poll,
            (bool)$room->getPersistantRoom()                                          => self::Persistent,
            $room->getRepeater() !== null || $room->getRepeaterProtoype() !== null => self::Series,
            default                                                                   => self::Meeting,
        };
    }
}
