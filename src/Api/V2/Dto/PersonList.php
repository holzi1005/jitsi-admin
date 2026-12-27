<?php

namespace App\Api\V2\Dto;

final readonly class PersonList
{
    /**
     * @param list<PersonView> $items
     */
    public function __construct(public array $items)
    {
    }
}
