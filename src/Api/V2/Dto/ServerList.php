<?php

namespace App\Api\V2\Dto;

final readonly class ServerList
{
    /**
     * @param list<ServerView> $items
     */
    public function __construct(public array $items)
    {
    }
}
