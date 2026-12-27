<?php

namespace App\Api\V2\Security;

use App\Api\V2\Problem\ProblemCode;
use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Finds the user by the "sub" claim only. It never creates a user and never falls back to e-mail or username.
 *
 * @implements UserProviderInterface<User>
 */
class ApiUserProvider implements UserProviderInterface
{
    public function __construct(private readonly UserRepository $userRepository)
    {
    }

    public function loadUserByIdentifier(string $identifier): User
    {
        // The collation of the database may ignore the case, therefore the second comparison
        $users = array_values(array_filter(
            $this->userRepository->findBy(['keycloakId' => $identifier]),
            static fn(User $user): bool => $user->getKeycloakId() === $identifier
        ));

        if (count($users) !== 1) {
            throw new ApiAuthenticationException(
                ProblemCode::USER_NOT_LINKED,
                'This account is not linked to a Meetling user. Sign in to the web interface once.'
            );
        }

        return $users[0];
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        throw new UnsupportedUserException('The API v2 is stateless.');
    }

    public function supportsClass(string $class): bool
    {
        return $class === User::class;
    }
}
