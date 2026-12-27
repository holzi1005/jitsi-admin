<?php

namespace App\UseCase\Conference;

use App\Entity\User;

final readonly class AddParticipantResult
{
    public function __construct(
        public string               $identifier,
        public AddParticipantStatus $status,
        public ?User                $user = null,
    ) {
    }
}
