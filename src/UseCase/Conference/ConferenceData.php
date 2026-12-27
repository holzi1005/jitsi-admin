<?php

namespace App\UseCase\Conference;

use App\Entity\User;

final readonly class ConferenceData
{
    public function __construct(
        public string             $name,
        public \DateTimeImmutable $start,
        public int                $durationMinutes,
        public int                $serverId,
        public ?string            $timeZone = null,
        public ?string            $agenda = null,
        public ?bool              $lobby = null,
        /** The person the conference is created for, the acting user has to be a deputy of this person */
        public ?User              $organizer = null,
    ) {
    }
}
