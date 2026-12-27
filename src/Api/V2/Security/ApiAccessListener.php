<?php

namespace App\Api\V2\Security;

use App\Api\V2\ApiPath;
use App\Api\V2\Problem\ApiProblemException;
use App\Api\V2\Problem\ProblemCode;
use App\Service\TermsAndConditions\TermsAndConditionsService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The one place where limits and scopes are enforced, before the input is read.
 * An action without a declared scope is not reachable.
 */
#[AsEventListener(event: KernelEvents::CONTROLLER, priority: 100)]
class ApiAccessListener
{
    public function __construct(
        private readonly ApiContext                $context,
        private readonly ApiRateLimiter            $rateLimiter,
        private readonly ApiAuthenticationFailure  $authenticationFailure,
        private readonly TermsAndConditionsService $termsAndConditionsService,
    ) {
    }

    public function __invoke(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !ApiPath::matches($request)) {
            return;
        }

        $this->rateLimiter->consumeRequest($request->isMethodSafe());

        $attributes = $event->getAttributes(RequiresScope::class);
        if ($attributes === []) {
            throw new \LogicException(sprintf('The route "%s" does not declare a scope.', $request->attributes->getString('_route')));
        }

        foreach ($attributes as $attribute) {
            if ($attribute->scope === null) {
                continue;
            }
            if (!$this->context->hasScope($attribute->scope)) {
                throw new ApiProblemException(
                    Response::HTTP_FORBIDDEN,
                    ProblemCode::INSUFFICIENT_SCOPE,
                    sprintf('The access token needs the scope "%s".', $attribute->scope),
                    [],
                    ['WWW-Authenticate' => $this->authenticationFailure->challenge(sprintf('error="insufficient_scope", scope="%s"', $attribute->scope))]
                );
            }
            if (!$this->termsAndConditionsService->hasAcceptedTerms($this->context->getUser())) {
                throw new ApiProblemException(
                    Response::HTTP_FORBIDDEN,
                    ProblemCode::TERMS_NOT_ACCEPTED,
                    'Accept the terms and conditions in the web interface first.'
                );
            }
        }
    }
}
