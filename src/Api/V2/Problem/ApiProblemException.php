<?php

namespace App\Api\V2\Problem;

class ApiProblemException extends \RuntimeException
{
    /**
     * @param array<int, array{field: string, message: string}> $errors
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int    $status,
        public readonly string $problemCode,
        public readonly string $detail,
        public readonly array  $errors = [],
        public readonly array  $headers = [],
    ) {
        parent::__construct($detail);
    }
}
