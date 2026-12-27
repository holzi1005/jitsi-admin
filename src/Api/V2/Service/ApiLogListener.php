<?php

namespace App\Api\V2\Service;

use App\Api\V2\ApiPath;
use App\Api\V2\Security\ApiContext;
use App\Helper\UidGeneratorHelper;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Writes one line per call: who did what through which client. No tokens, no e-mail addresses, no contents.
 * Path parameters are safe because the routes accept ids only.
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: -50)]
class ApiLogListener
{
    /** Request attribute: API id of the person the user acted for as a deputy */
    public const string ON_BEHALF_OF = '_api_v2_on_behalf_of';
    /** Request attribute: id of the conference created by this call */
    public const string CREATED = '_api_v2_created';

    public function __construct(
        #[Autowire(service: 'monolog.logger.api')]
        private readonly LoggerInterface $logger,
        private readonly ApiContext      $context,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !ApiPath::matches($request)) {
            return;
        }

        $requestId = UidGeneratorHelper::generate();
        $response  = $event->getResponse();
        $response->headers->set('X-Request-Id', $requestId);
        $response->headers->set('Cache-Control', 'no-store');

        /** @var array<string, string> $parameters */
        $parameters = $request->attributes->all('_route_params');
        $this->logger->info('API v2 call', [
            'request_id'     => $requestId,
            'user'           => $this->context->findUser()?->getApiId(),
            'client'         => $this->context->getClient(),
            'on_behalf_of'   => $request->attributes->get(self::ON_BEHALF_OF),
            'method'         => $request->getRealMethod(),
            'route'          => $request->attributes->get('_route'),
            'conference_id'  => $request->attributes->get(self::CREATED) ?? $parameters['id'] ?? null,
            'participant_id' => $parameters['participantId'] ?? null,
            'status'         => $response->getStatusCode(),
        ]);
    }
}
