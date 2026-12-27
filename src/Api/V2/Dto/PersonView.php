<?php

namespace App\Api\V2\Dto;

final readonly class PersonView
{
    public function __construct(
        public string $id,
        public string $name,
    ) {
    }
}
