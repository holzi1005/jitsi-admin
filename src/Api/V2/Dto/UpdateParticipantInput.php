<?php

namespace App\Api\V2\Dto;

/**
 * Target values, not switches. Fields that are missing or null stay as they are.
 */
final readonly class UpdateParticipantInput
{
    public function __construct(
        public ?bool $moderator = null,
        public ?bool $lobbyModerator = null,
    ) {
    }
}
