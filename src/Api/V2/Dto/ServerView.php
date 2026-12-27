<?php

namespace App\Api\V2\Dto;

use OpenApi\Attributes as OA;

final readonly class ServerView
{
    /**
     * @param list<string> $features
     */
    public function __construct(
        public int    $id,
        public string $name,
        #[OA\Property(description: 'Functions that can be used in a conference, new ones may be added', example: ['chat', 'whiteboard', 'etherpad'])]
        public array  $features,
    ) {
    }
}
