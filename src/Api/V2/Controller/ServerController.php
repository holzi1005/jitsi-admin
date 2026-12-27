<?php

namespace App\Api\V2\Controller;

use App\Api\V2\Dto\ServerList;
use App\Api\V2\Mapper\ApiMapper;
use App\Api\V2\Security\ApiScope;
use App\Api\V2\Security\RequiresScope;
use App\Service\ServerUserManagment;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Servers')]
class ServerController extends ApiController
{
    #[Route(path: '/api/v2/servers', name: 'api_v2_servers', options: ['i18n' => false], methods: ['GET'])]
    #[RequiresScope(ApiScope::SERVERS_READ)]
    #[OA\Get(summary: 'Servers the user can create conferences on')]
    #[OA\Response(response: 200, description: 'Servers', content: new Model(type: ServerList::class))]
    public function list(ServerUserManagment $serverUserManagment, ApiMapper $mapper): JsonResponse
    {
        $servers = array_values($serverUserManagment->getServersFromUser($this->getApiUser()));

        return $this->respond(new ServerList(array_map($mapper->server(...), $servers)));
    }
}
