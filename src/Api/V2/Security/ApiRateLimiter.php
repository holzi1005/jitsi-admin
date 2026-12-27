<?php

namespace App\Api\V2\Security;

use App\Api\V2\Problem\ApiProblemException;
use App\Api\V2\Problem\ProblemCode;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Limits per user and client.
 */
class ApiRateLimiter
{
    public function __construct(
        private readonly ApiContext                  $context,
        #[Autowire(service: 'limiter.api_v2_read')]
        private readonly RateLimiterFactoryInterface $readLimiter,
        #[Autowire(service: 'limiter.api_v2_write')]
        private readonly RateLimiterFactoryInterface $writeLimiter,
        #[Autowire(service: 'limiter.api_v2_invitation')]
        private readonly RateLimiterFactoryInterface $invitationLimiter,
    ) {
    }

    public function consumeRequest(bool $isRead): void
    {
        $this->consume($isRead ? $this->readLimiter : $this->writeLimiter, 1);
    }

    public function consumeInvitations(int $count): void
    {
        if ($count > 0) {
            $this->consume($this->invitationLimiter, $count);
        }
    }

    private function consume(RateLimiterFactoryInterface $factory, int $tokens): void
    {
        $limiter = $factory->create($this->context->getUser()->getId() . '|' . $this->context->getClient());

        try {
            $limit = $limiter->consume($tokens);
        } catch (\InvalidArgumentException) {
            // More at once than the limit allows at all
            throw $this->createProblem(3600);
        }

        if (!$limit->isAccepted()) {
            throw $this->createProblem(max(1, $limit->getRetryAfter()->getTimestamp() - time()));
        }
    }

    private function createProblem(int $retryAfter): ApiProblemException
    {
        return new ApiProblemException(
            Response::HTTP_TOO_MANY_REQUESTS,
            ProblemCode::RATE_LIMITED,
            'Too many requests.',
            [],
            ['Retry-After' => (string)$retryAfter]
        );
    }
}
