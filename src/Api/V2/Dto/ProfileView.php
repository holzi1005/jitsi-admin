<?php

namespace App\Api\V2\Dto;

final readonly class ProfileView
{
    public function __construct(
        public string  $id,
        public string  $name,
        public ?string $firstName,
        public ?string $lastName,
        public ?string $email,
        public ?string $timeZone,
    ) {
    }
}
