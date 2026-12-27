<?php

namespace App\Api\V2\Dto;

final readonly class ServerReference
{
    public function __construct(
        public int    $id,
        public string $name,
    ) {
    }
}
