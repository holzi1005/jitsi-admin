<?php

namespace App\Api\V2\Security;

use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * The token itself is genuine, but the API does not act for its owner.
 */
class ApiAuthenticationException extends AuthenticationException
{
    public function __construct(public readonly string $problemCode, public readonly string $detail)
    {
        parent::__construct($detail);
    }
}
