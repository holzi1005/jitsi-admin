<?php

namespace App\UseCase\Conference;

/**
 * Reasons why a use case refuses to act. The values are part of the API v2 and must stay stable.
 */
enum ConferenceError: string
{
    case NotAllowed           = 'forbidden';
    case NotADeputy           = 'delegation_missing';
    case ServerNotAvailable   = 'server_not_available';
    case Invalid              = 'conference_invalid';
    case InPast               = 'conference_in_past';
    case Running              = 'conference_running';
    case Started              = 'conference_started';
    case TimeZoneNotAllowed   = 'time_zone_not_allowed';
    case LobbyNotAvailable    = 'lobby_not_available';
    case NotAParticipant      = 'participant_not_found';
    case OrganizerImmutable   = 'organizer_immutable';
    case RoleLocked           = 'role_locked';
    case DeletionFailed       = 'deletion_failed';
}
