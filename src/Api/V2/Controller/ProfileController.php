<?php

namespace App\Api\V2\Controller;

use App\Api\V2\Dto\PersonList;
use App\Api\V2\Dto\ProfileView;
use App\Api\V2\Mapper\ApiMapper;
use App\Api\V2\Security\ApiScope;
use App\Api\V2\Security\RequiresScope;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Profile')]
class ProfileController extends ApiController
{
    #[Route(path: '/api/v2/me', name: 'api_v2_me', options: ['i18n' => false], methods: ['GET'])]
    #[RequiresScope(null)]
    #[OA\Get(summary: 'The user the token belongs to')]
    #[OA\Response(response: 200, description: 'Profile', content: new Model(type: ProfileView::class))]
    public function show(ApiMapper $mapper): JsonResponse
    {
        return $this->respond($mapper->profile($this->getApiUser()));
    }

    #[Route(path: '/api/v2/me/delegations', name: 'api_v2_me_delegations', options: ['i18n' => false], methods: ['GET'])]
    #[RequiresScope(ApiScope::CONFERENCES_READ)]
    #[OA\Get(summary: 'People the user may act for as a deputy')]
    #[OA\Response(response: 200, description: 'People', content: new Model(type: PersonList::class))]
    public function delegations(ApiMapper $mapper): JsonResponse
    {
        $people = [];
        foreach ($this->getApiUser()->getManagers() as $manager) {
            $people[$manager->getApiId()] = $mapper->person($manager);
        }

        return $this->respond(new PersonList(array_values($people)));
    }
}
