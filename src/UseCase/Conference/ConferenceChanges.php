<?php

namespace App\UseCase\Conference;

/**
 * Null means "leave as it is". An empty agenda removes the agenda.
 */
final readonly class ConferenceChanges
{
    public function __construct(
        public ?string             $name = null,
        public ?\DateTimeImmutable $start = null,
        public ?int                $durationMinutes = null,
        public ?int                $serverId = null,
        public ?string             $timeZone = null,
        public ?string             $agenda = null,
        public ?bool               $lobby = null,
    ) {
    }
}
