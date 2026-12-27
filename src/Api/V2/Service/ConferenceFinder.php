<?php

namespace App\Api\V2\Service;

use App\Api\V2\Dto\ConferenceType;
use App\Api\V2\Problem\ApiProblemException;
use App\Api\V2\Problem\ProblemCode;
use App\Api\V2\Security\ConferenceVoter;
use App\Entity\Rooms;
use App\Repository\RoomsRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Loads a conference together with the check whether the user may do what is asked for.
 */
class ConferenceFinder
{
    public function __construct(
        private readonly RoomsRepository               $roomsRepository,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    /**
     * A conference the user cannot see looks the same as one that does not exist.
     */
    public function get(string $id, string $attribute = ConferenceVoter::VIEW): Rooms
    {
        $room = $this->roomsRepository->findOneBy(['uidReal' => $id]);
        if (!$room || !$this->authorizationChecker->isGranted(ConferenceVoter::VIEW, $room)) {
            throw new ApiProblemException(Response::HTTP_NOT_FOUND, ProblemCode::NOT_FOUND, 'This conference does not exist.');
        }
        if (!$this->authorizationChecker->isGranted($attribute, $room)) {
            throw new ApiProblemException(Response::HTTP_FORBIDDEN, ProblemCode::FORBIDDEN, 'You are not allowed to do this with this conference.');
        }

        return $room;
    }

    /**
     * Series, polls and permanent rooms can only be read for now.
     */
    public function getForChange(string $id, string $attribute): Rooms
    {
        $room = $this->get($id, $attribute);
        if (ConferenceType::fromRoom($room) !== ConferenceType::Meeting) {
            throw new ApiProblemException(
                Response::HTTP_CONFLICT,
                ProblemCode::READ_ONLY_TYPE,
                'Series, polls and permanent rooms can only be changed in the web interface.'
            );
        }

        return $room;
    }
}
