<?php

namespace App\Api\V2\Security;

use App\Api\V2\ApiPath;
use App\Api\V2\Problem\ProblemCode;
use App\Api\V2\Problem\ProblemResponseFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Runs before routing and firewall: as long as the API is switched off, it looks as if it did not exist.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 200)]
class ApiAvailabilityListener
{
    /** Bytes, enough for the longest agenda in JSON */
    private const int MAX_BODY_SIZE = 262144;

    public function __construct(
        private readonly ProblemResponseFactory $problems,
        #[Autowire(param: 'api_v2.enabled')]
        private readonly bool                   $enabled,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!ApiPath::matches($request) && $request->getPathInfo() !== ApiPath::RESOURCE_METADATA) {
            return;
        }

        if (!$this->enabled) {
            $event->setResponse($this->problems->create(Response::HTTP_NOT_FOUND, ProblemCode::NOT_FOUND, 'There is nothing at this address.'));
            return;
        }

        if ((int)$request->headers->get('Content-Length', '0') > self::MAX_BODY_SIZE || strlen($request->getContent()) > self::MAX_BODY_SIZE) {
            $event->setResponse($this->problems->create(
                Response::HTTP_REQUEST_ENTITY_TOO_LARGE,
                ProblemCode::PAYLOAD_TOO_LARGE,
                'The request is too large.'
            ));
        }
    }
}
