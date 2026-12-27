<?php

namespace App\Api\V2\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ConferenceListQuery
{
    public function __construct(
        #[Rfc3339]
        #[OA\Property(description: 'Only conferences that end after this point in time. Encode the plus sign as %2B.', format: 'date-time')]
        public ?string              $from = null,
        #[Rfc3339]
        #[OA\Property(description: 'Only conferences that start before this point in time', format: 'date-time')]
        public ?string              $to = null,
        public ConferenceCollection $collection = ConferenceCollection::Scheduled,
        #[Assert\Range(min: 1, max: 100)]
        public int                  $limit = 50,
        #[Assert\Length(max: 255)]
        public ?string              $cursor = null,
    ) {
    }
}
