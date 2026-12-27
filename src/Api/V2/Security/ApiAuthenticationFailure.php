<?php

namespace App\Api\V2\Security;

use App\Api\V2\Problem\ProblemCode;
use App\Api\V2\Problem\ProblemResponseFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Answers calls without a usable token. The header leads clients to the authorization server (RFC 9728).
 */
class ApiAuthenticationFailure implements AuthenticationFailureHandlerInterface, AuthenticationEntryPointInterface
{
    public function __construct(
        private readonly ProblemResponseFactory $problems,
        private readonly UrlGeneratorInterface  $urlGenerator,
    ) {
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->problems->create(
            Response::HTTP_UNAUTHORIZED,
            ProblemCode::TOKEN_MISSING,
            'Send an access token in the Authorization header.',
            [],
            ['WWW-Authenticate' => $this->challenge()]
        );
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        if ($exception instanceof ApiAuthenticationException) {
            return $this->problems->create(Response::HTTP_FORBIDDEN, $exception->problemCode, $exception->detail);
        }

        return $this->problems->create(
            Response::HTTP_UNAUTHORIZED,
            ProblemCode::INVALID_TOKEN,
            'The access token is not valid.',
            [],
            ['WWW-Authenticate' => $this->challenge('error="invalid_token"')]
        );
    }

    /**
     * Header value of RFC 6750, section 3
     */
    public function challenge(string $parameters = ''): string
    {
        $metadata = $this->urlGenerator->generate('api_v2_resource_metadata', [], UrlGeneratorInterface::ABSOLUTE_URL);

        return 'Bearer resource_metadata="' . $metadata . '"' . ($parameters !== '' ? ', ' . $parameters : '');
    }
}
