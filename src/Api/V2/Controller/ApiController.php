<?php

namespace App\Api\V2\Controller;

use App\Api\V2\Security\ApiContext;
use App\Api\V2\Service\ApiLogListener;
use App\Entity\Rooms;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Service\Attribute\Required;

abstract class ApiController extends AbstractController
{
    /**
     * Characters allowed in an id. Anything else, an e-mail address for example, never reaches an action or the log.
     */
    protected const string ID = '[A-Za-z0-9_-]{1,36}';

    private ApiContext $context;

    #[Required]
    public function setContext(ApiContext $context): void
    {
        $this->context = $context;
    }

    protected function getApiUser(): User
    {
        return $this->context->getUser();
    }

    /**
     * @param array<string, string> $headers
     */
    protected function respond(object $view, int $status = 200, array $headers = []): JsonResponse
    {
        return $this->json($view, $status, $headers);
    }

    /**
     * A deputy works on a conference of somebody else: the log names both.
     */
    protected function logDeputy(Request $request, Rooms $room): void
    {
        $organizer = $room->getModerator();
        if ($organizer !== null && $organizer !== $this->getApiUser()) {
            $request->attributes->set(ApiLogListener::ON_BEHALF_OF, $organizer->getApiId());
        }
    }
}
