<?php

namespace App\Api\V2\Dto;

use App\UseCase\Conference\AddParticipantStatus;
use OpenApi\Attributes as OA;

/**
 * Says nothing about whether the address had an account before.
 */
final readonly class InvitationResult
{
    public function __construct(
        public string               $email,
        public AddParticipantStatus $status,
        #[OA\Property(description: 'Null if the person was not added')]
        public ?string              $participantId,
    ) {
    }
}
