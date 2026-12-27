<?php

namespace App\Api\V2\Security;

use App\Api\V2\Problem\ProblemCode;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Event\AuthenticationTokenCreatedEvent;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/**
 * Signature, issuer, audience and lifetime have been verified when these listeners run.
 */
class TokenClaimsListener
{
    /**
     * Runs before anything loads the user.
     */
    #[AsEventListener(dispatcher: 'security.event_dispatcher.api_v2', priority: 1024)]
    public function rejectForeignTokens(CheckPassportEvent $event): void
    {
        $claims = $this->getClaims($event->getPassport());

        // Keycloak marks its tokens: "Bearer" is an access token, "ID" and "Refresh" are not
        if (isset($claims['typ']) && $claims['typ'] !== 'Bearer') {
            throw new BadCredentialsException('Not an access token.');
        }

        $username = $claims['preferred_username'] ?? null;
        if (is_string($username) && str_starts_with($username, 'service-account-')) {
            throw new ApiAuthenticationException(ProblemCode::SERVICE_ACCOUNT, 'The API acts for people only, not for service accounts.');
        }
    }

    #[AsEventListener(dispatcher: 'security.event_dispatcher.api_v2')]
    public function keepClaims(AuthenticationTokenCreatedEvent $event): void
    {
        $claims = $this->getClaims($event->getPassport());
        $scope  = $claims['scope'] ?? '';
        $client = $claims['azp'] ?? $claims['client_id'] ?? '';
        $token  = $event->getAuthenticatedToken();

        $token->setAttribute(ApiContext::SCOPES, is_string($scope) ? array_values(array_filter(explode(' ', $scope))) : []);
        $token->setAttribute(ApiContext::CLIENT, is_string($client) ? $client : '');
    }

    /**
     * @return array<string, mixed>
     */
    private function getClaims(Passport $passport): array
    {
        $badge = $passport->getBadge(UserBadge::class);

        return $badge instanceof UserBadge ? $badge->getAttributes() ?? [] : [];
    }
}
