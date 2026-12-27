<?php

namespace App\Api\V2\Service;

use App\Api\V2\Problem\ApiProblemException;
use App\Api\V2\Problem\ProblemCode;
use App\Entity\Rooms;
use App\Entity\User;
use App\Repository\ApiIdempotencyKeyRepository;
use App\UseCase\Conference\ConferenceException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes sure that repeated and parallel calls with the same Idempotency-Key create one conference only.
 */
class IdempotentCreation
{
    private const string LIFETIME = 'PT24H';

    public function __construct(private readonly ApiIdempotencyKeyRepository $repository)
    {
    }

    /**
     * @param callable(): Rooms $create
     * @return array{Rooms, bool} the conference and whether it is the result of an earlier call
     */
    public function run(User $user, string $key, string $request, callable $create): array
    {
        if (!preg_match('/^[\x21-\x7e]{1,255}$/', $key)) {
            throw new ApiProblemException(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                ProblemCode::VALIDATION_FAILED,
                'The Idempotency-Key is not valid.',
                [['field' => 'Idempotency-Key', 'message' => 'Use 1 to 255 visible ASCII characters.']]
            );
        }

        $keyHash     = hash('sha256', $key);
        $requestHash = hash('sha256', $request);
        if (!$this->repository->claim($user, $keyHash, $requestHash, new \DateInterval(self::LIFETIME))) {
            return [$this->getEarlierResult($user, $keyHash, $requestHash), true];
        }

        try {
            $room = $create();
        } catch (ApiProblemException | ConferenceException $e) {
            // Refused before anything was stored, so the key may be used again.
            // After any other error the conference may exist: the key stays taken to prevent a second one.
            $this->repository->release($user, $keyHash);
            throw $e;
        }
        $this->repository->complete($user, $keyHash, $room);

        return [$room, false];
    }

    private function getEarlierResult(User $user, string $keyHash, string $requestHash): Rooms
    {
        $entry = $this->repository->findOneBy(['user' => $user, 'keyHash' => $keyHash]);
        if ($entry && $entry->getRequestHash() !== $requestHash) {
            throw new ApiProblemException(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                ProblemCode::IDEMPOTENCY_MISMATCH,
                'This Idempotency-Key was used for a different request.'
            );
        }

        $room = $entry?->getRoom();
        if (!$room) {
            throw new ApiProblemException(
                Response::HTTP_CONFLICT,
                ProblemCode::IDEMPOTENCY_IN_PROGRESS,
                'A call with this Idempotency-Key is still running or was interrupted. If this does not change, look for the conference in the list.',
                [],
                ['Retry-After' => '2']
            );
        }
        if ($room->getModerator() === null) {
            throw new ApiProblemException(Response::HTTP_CONFLICT, ProblemCode::IDEMPOTENCY_GONE, 'The conference of this Idempotency-Key was deleted.');
        }

        return $room;
    }
}
