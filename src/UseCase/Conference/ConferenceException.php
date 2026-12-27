<?php

namespace App\UseCase\Conference;

class ConferenceException extends \DomainException
{
    /**
     * @param array<int, string> $messages Translated texts for the person in front of the screen
     */
    public function __construct(
        public readonly ConferenceError $error,
        public readonly array           $messages = [],
    ) {
        parent::__construct($error->value);
    }
}
