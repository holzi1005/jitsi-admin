<?php

namespace App\UseCase\Conference;

enum AddParticipantStatus: string
{
    case Invited            = 'invited';
    case AlreadyParticipant = 'already_participant';
    /** Unknown address while new users may not be created, or no valid address */
    case Rejected           = 'rejected';
    /** Adding this person is not allowed or failed */
    case Failed             = 'failed';
}
