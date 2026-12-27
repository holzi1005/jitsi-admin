<?php

namespace App\Api\V2\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Runs changes of one conference one after the other, across all containers.
 */
class ConferenceLock
{
    private const float LIFETIME_IN_SECONDS = 120.0;

    public function __construct(
        #[Autowire(service: 'app.api_v2.lock_factory')]
        private readonly LockFactory $lockFactory,
    ) {
    }

    /**
     * The conference has to be loaded inside of $change. Otherwise it may be older than the call this one waited for.
     *
     * @template T
     * @param callable(): T $change
     * @return T
     */
    public function run(string $conferenceId, callable $change): mixed
    {
        $lock = $this->lockFactory->createLock('api_v2_conference_' . strtolower($conferenceId), self::LIFETIME_IN_SECONDS);
        $lock->acquire(true);
        try {
            return $change();
        } finally {
            $lock->release();
        }
    }
}
