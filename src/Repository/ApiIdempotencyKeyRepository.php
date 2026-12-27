<?php

namespace App\Repository;

use App\Entity\ApiIdempotencyKey;
use App\Entity\Rooms;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ApiIdempotencyKey>
 */
class ApiIdempotencyKeyRepository extends ServiceEntityRepository
{
    private const string TABLE = 'api_idempotency_key';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ApiIdempotencyKey::class);
    }

    /**
     * Claims the key for the caller. False means that an earlier or parallel call already owns it.
     */
    public function claim(User $user, string $keyHash, string $requestHash, \DateInterval $lifetime): bool
    {
        $connection = $this->getEntityManager()->getConnection();
        $now        = new \DateTimeImmutable();

        $connection->executeStatement(
            'DELETE FROM ' . self::TABLE . ' WHERE expires_at <= :now',
            ['now' => $now],
            ['now' => Types::DATETIME_IMMUTABLE]
        );

        try {
            // In a transaction of its own: PostgreSQL would reject everything after the failed insert otherwise
            $connection->transactional(static function (Connection $connection) use ($user, $keyHash, $requestHash, $lifetime, $now): void {
                $connection->insert(
                    self::TABLE,
                    [
                        'user_id'      => $user->getId(),
                        'key_hash'     => $keyHash,
                        'request_hash' => $requestHash,
                        'created_at'   => $now,
                        'expires_at'   => $now->add($lifetime),
                    ],
                    ['created_at' => Types::DATETIME_IMMUTABLE, 'expires_at' => Types::DATETIME_IMMUTABLE]
                );
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function complete(User $user, string $keyHash, Rooms $room): void
    {
        $this->getEntityManager()->getConnection()->update(
            self::TABLE,
            ['room_id' => $room->getId()],
            ['user_id' => $user->getId(), 'key_hash' => $keyHash]
        );
    }

    public function release(User $user, string $keyHash): void
    {
        $this->getEntityManager()->getConnection()->delete(self::TABLE, ['user_id' => $user->getId(), 'key_hash' => $keyHash]);
    }
}
