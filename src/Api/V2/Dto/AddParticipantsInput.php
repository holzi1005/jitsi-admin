<?php

namespace App\Api\V2\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class AddParticipantsInput
{
    /**
     * @param list<string> $emails
     */
    public function __construct(
        #[Assert\Count(min: 1, max: 50)]
        #[Assert\All([
            new Assert\NotBlank(),
            new Assert\Type('string'),
            new Assert\Email(mode: Assert\Email::VALIDATION_MODE_HTML5),
            new Assert\Length(max: 255),
        ])]
        public array $emails,
    ) {
    }
}
