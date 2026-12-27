<?php

namespace App\Api\V2\Dto;

use OpenApi\Attributes as OA;

/**
 * Error format of RFC 9457. Only used to describe the responses.
 */
#[OA\Schema(required: ['type', 'title', 'status', 'code', 'detail'])]
final readonly class ProblemView
{
    /**
     * @param list<ProblemErrorView>|null $errors
     */
    public function __construct(
        public string $type,
        public string $title,
        public int    $status,
        #[OA\Property(description: 'Stable, meant for programs', example: 'validation_failed')]
        public string $code,
        #[OA\Property(description: 'Meant for people, may change')]
        public string $detail,
        public ?array $errors = null,
    ) {
    }
}
