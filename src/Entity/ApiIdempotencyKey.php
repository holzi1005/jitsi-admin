<?php

namespace App\Entity;

use App\Repository\ApiIdempotencyKeyRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Remembers which conference an Idempotency-Key of the API v2 has created.
 * Rows are written by the repository with plain SQL: the unique index decides between parallel calls.
 */
#[ORM\Entity(repositoryClass: ApiIdempotencyKeyRepository::class, readOnly: true)]
#[ORM\Table(name: 'api_idempotency_key')]
#[ORM\UniqueConstraint(name: 'uniq_api_idempotency_user_key', fields: ['user', 'keyHash'])]
#[ORM\Index(fields: ['room'], name: 'idx_api_idempotency_room')]
#[ORM\Index(fields: ['expiresAt'], name: 'idx_api_idempotency_expires_at')]
class ApiIdempotencyKey
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User               $user,
        #[ORM\Column(length: 64)]
        private string             $keyHash,
        #[ORM\Column(length: 64)]
        private string             $requestHash,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $createdAt,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $expiresAt,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        private ?Rooms             $room = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getKeyHash(): string
    {
        return $this->keyHash;
    }

    public function getRequestHash(): string
    {
        return $this->requestHash;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getRoom(): ?Rooms
    {
        return $this->room;
    }
}
