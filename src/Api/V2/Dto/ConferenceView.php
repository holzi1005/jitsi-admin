<?php

namespace App\Api\V2\Dto;

use OpenApi\Attributes as OA;

final readonly class ConferenceView
{
    public function __construct(
        public string          $id,
        public string          $name,
        public ConferenceType  $type,
        #[OA\Property(description: 'Start with the offset of the conference time zone, null for permanent rooms and polls', format: 'date-time')]
        public ?string         $start,
        #[OA\Property(format: 'date-time')]
        public ?string         $end,
        public int             $durationMinutes,
        public string          $timeZone,
        public ?string         $agenda,
        public bool            $lobby,
        public ServerReference $server,
        public PersonView      $organizer,
        public PermissionsView $permissions,
        #[OA\Property(description: 'For signed-in users, contains no personal invitation')]
        public string          $joinUrl,
    ) {
    }
}
