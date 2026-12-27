<?php

namespace App\Api\V2\Dto;

use OpenApi\Attributes as OA;

final readonly class ParticipantView
{
    public function __construct(
        public string  $id,
        #[OA\Property(description: 'Null if only the e-mail address is known and you may not see it')]
        public ?string $name,
        #[OA\Property(description: 'Only for the person itself and for those who manage the participants')]
        public ?string $email,
        public bool    $organizer,
        public bool    $moderator,
        public bool    $lobbyModerator,
    ) {
    }
}
