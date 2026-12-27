<?php

namespace App\Api\V2\Service;

use App\Api\V2\Problem\ApiProblemException;
use App\Api\V2\Problem\ProblemCode;
use App\Entity\Rooms;
use Symfony\Component\HttpFoundation\Response;

/**
 * Position behind the last conference of a page. It grants nothing, the list is always filtered by the user.
 */
final readonly class ConferenceCursor
{
    public function __construct(
        public int  $roomId,
        public ?int $start,
    ) {
    }

    public static function after(Rooms $room): self
    {
        return new self((int)$room->getId(), $room->getStartUtc()?->getTimestamp());
    }

    public function encode(): string
    {
        return rtrim(strtr(base64_encode((string)json_encode([$this->roomId, $this->start])), '+/', '-_'), '=');
    }

    public static function decode(string $cursor): self
    {
        $data = json_decode((string)base64_decode(strtr($cursor, '-_', '+/'), true), true);
        if (!is_array($data) || count($data) !== 2 || !is_int($data[0] ?? null) || !(is_int($data[1] ?? null) || ($data[1] ?? null) === null)) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, ProblemCode::INVALID_CURSOR, 'The cursor is not valid.');
        }

        return new self($data[0], $data[1]);
    }
}
