<?php

namespace App\Api\V2\Dto;

/**
 * What a conference list contains.
 */
enum ConferenceCollection: string
{
    /** Meetings and dates of a series within the period */
    case Scheduled  = 'scheduled';
    /** Permanent rooms, the period does not matter */
    case Persistent = 'persistent';
    /** Scheduling polls, the period does not matter */
    case Poll       = 'poll';
}
