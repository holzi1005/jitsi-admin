<?php

namespace App\Api\V2\Dto;

final readonly class ParticipantList
{
    /**
     * @param list<ParticipantView> $items
     */
    public function __construct(public array $items)
    {
    }
}
