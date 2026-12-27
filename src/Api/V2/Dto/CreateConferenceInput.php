<?php

namespace App\Api\V2\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateConferenceInput
{
    /** The same choice as in the web interface */
    public const array DURATIONS = [15, 30, 45, 60, 75, 90, 105, 120, 150, 180, 210, 240, 270, 300, 330, 360, 390, 420, 450, 480];

    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 255)]
        public string  $name,
        #[Rfc3339(stored: true)]
        #[OA\Property(description: 'Start with offset', format: 'date-time', example: '2027-01-31T14:00:00+01:00')]
        public string  $start,
        #[Assert\Choice(choices: self::DURATIONS)]
        public int     $durationMinutes,
        #[OA\Property(description: 'Id from GET /api/v2/servers')]
        public int     $serverId,
        #[Assert\Timezone]
        #[OA\Property(description: 'IANA name. Without it the default of the web interface applies.', example: 'Europe/Berlin')]
        public ?string $timeZone = null,
        #[Assert\Length(max: 65535, countUnit: Assert\Length::COUNT_BYTES)]
        public ?string $agenda = null,
        public ?bool   $lobby = null,
        #[Assert\Uuid]
        #[OA\Property(description: 'Id from GET /api/v2/me/delegations. This person becomes the organizer.')]
        public ?string $onBehalfOf = null,
    ) {
    }
}
