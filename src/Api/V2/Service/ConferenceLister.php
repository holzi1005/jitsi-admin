<?php

namespace App\Api\V2\Service;

use App\Api\V2\Dto\ConferenceCollection;
use App\Api\V2\Dto\ConferenceList;
use App\Api\V2\Dto\ConferenceListQuery;
use App\Api\V2\Dto\Rfc3339;
use App\Api\V2\Mapper\ApiMapper;
use App\Api\V2\Problem\ApiProblemException;
use App\Api\V2\Problem\ProblemCode;
use App\Entity\User;
use App\Repository\RoomsRepository;
use Symfony\Component\HttpFoundation\Response;

class ConferenceLister
{
    private const int MAX_DAYS     = 366;
    private const int DEFAULT_DAYS = 90;

    public function __construct(
        private readonly RoomsRepository $roomsRepository,
        private readonly ApiMapper       $mapper,
    ) {
    }

    public function list(User $user, ConferenceListQuery $query): ConferenceList
    {
        $cursor = $query->cursor !== null ? ConferenceCursor::decode($query->cursor) : null;

        if ($query->collection === ConferenceCollection::Scheduled) {
            [$from, $to] = $this->getPeriod($query, $cursor);
            $rooms       = $this->roomsRepository->findScheduledForApi($user, $from, $to, $query->limit + 1, $cursor?->start, $cursor?->roomId);
        } else {
            $rooms = $this->roomsRepository->findUndatedForApi(
                $user,
                $query->collection === ConferenceCollection::Persistent,
                $query->limit + 1,
                $cursor?->roomId
            );
        }

        $page       = array_slice($rooms, 0, $query->limit);
        $nextCursor = count($rooms) > $query->limit ? ConferenceCursor::after($page[$query->limit - 1])->encode() : null;

        return new ConferenceList(array_map($this->mapper->conference(...), $page), $nextCursor);
    }

    /**
     * @return array{\DateTimeImmutable, \DateTimeImmutable}
     */
    private function getPeriod(ConferenceListQuery $query, ?ConferenceCursor $cursor): array
    {
        if ($cursor !== null && $cursor->start === null) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, ProblemCode::INVALID_CURSOR, 'The cursor belongs to another list.');
        }

        $from = $query->from !== null ? Rfc3339::parse($query->from) : null;
        $to   = $query->to !== null ? Rfc3339::parse($query->to) : null;
        $from ??= new \DateTimeImmutable();
        $to ??= $from->modify('+' . self::DEFAULT_DAYS . ' days');

        if ($to <= $from || $to > $from->modify('+' . self::MAX_DAYS . ' days')) {
            throw new ApiProblemException(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                ProblemCode::VALIDATION_FAILED,
                'The period is not valid.',
                [['field' => 'to', 'message' => sprintf('Has to be after "from" and at most %d days later.', self::MAX_DAYS)]]
            );
        }

        return [$from, $to];
    }
}
