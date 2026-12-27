<?php

namespace App\Api\V2\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Who is calling. Holds no data itself: RoadRunner uses the same service for the requests of different users.
 */
class ApiContext
{
    public const string SCOPES = 'api_v2.scopes';
    public const string CLIENT = 'api_v2.client';

    public function __construct(private readonly TokenStorageInterface $tokenStorage)
    {
    }

    public function findUser(): ?User
    {
        $user = $this->tokenStorage->getToken()?->getUser();

        return $user instanceof User ? $user : null;
    }

    public function getUser(): User
    {
        return $this->findUser() ?? throw new \LogicException('The API v2 was called without a user.');
    }

    public function hasScope(string $scope): bool
    {
        $token = $this->tokenStorage->getToken();

        return $token !== null && $token->hasAttribute(self::SCOPES) && in_array($scope, $token->getAttribute(self::SCOPES), true);
    }

    public function getClient(): string
    {
        $token = $this->tokenStorage->getToken();

        return $token !== null && $token->hasAttribute(self::CLIENT) ? $token->getAttribute(self::CLIENT) : '';
    }
}
