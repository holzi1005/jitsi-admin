<?php

namespace App\Api\V2\Dto;

use OpenApi\Attributes as OA;

final readonly class ConferenceList
{
    /**
     * @param list<ConferenceView> $items
     */
    public function __construct(
        public array   $items,
        #[OA\Property(description: 'Pass it as cursor to get the next page, null on the last page')]
        public ?string $nextCursor,
    ) {
    }
}
