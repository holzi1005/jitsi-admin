<?php

namespace App\Api\V2\Dto;

final readonly class InvitationResultList
{
    /**
     * @param list<InvitationResult> $items
     */
    public function __construct(public array $items)
    {
    }
}
