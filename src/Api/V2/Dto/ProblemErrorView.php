<?php

namespace App\Api\V2\Dto;

final readonly class ProblemErrorView
{
    public function __construct(
        public string $field,
        public string $message,
    ) {
    }
}
