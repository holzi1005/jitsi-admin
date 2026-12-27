<?php

namespace App\Api\V2\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Fields that are missing or null stay as they are.
 */
final readonly class UpdateConferenceInput
{
    public function __construct(
        #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
        #[Assert\Length(max: 255)]
        public ?string $name = null,
        #[Rfc3339(stored: true)]
        #[OA\Property(description: 'Start with offset', format: 'date-time', example: '2027-01-31T14:00:00+01:00')]
        public ?string $start = null,
        #[Assert\Choice(choices: CreateConferenceInput::DURATIONS)]
        public ?int    $durationMinutes = null,
        #[OA\Property(description: 'Moves the conference to another server')]
        public ?int    $serverId = null,
        #[Assert\Timezone]
        #[OA\Property(description: 'IANA name. The point in time of the start does not change.')]
        public ?string $timeZone = null,
        #[Assert\Length(max: 65535, countUnit: Assert\Length::COUNT_BYTES)]
        #[OA\Property(description: 'An empty text removes the agenda.')]
        public ?string $agenda = null,
        public ?bool   $lobby = null,
    ) {
    }
}
