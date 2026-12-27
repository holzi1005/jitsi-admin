<?php

namespace App\Api\V2\Security;

/**
 * Every action of the API v2 has to declare the scope it needs.
 * Null means that any valid token of a user is enough.
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final readonly class RequiresScope
{
    public function __construct(public ?string $scope)
    {
    }
}
