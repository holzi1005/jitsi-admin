<?php

namespace App\Api\V2\Controller;

use App\Api\V2\ApiPath;
use App\Api\V2\Security\ApiScope;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Tells clients where to get a token (RFC 9728). Public.
 */
#[AsController]
class ResourceMetadataController
{
    #[Route(path: ApiPath::RESOURCE_METADATA, name: 'api_v2_resource_metadata', options: ['i18n' => false], methods: ['GET'])]
    public function __invoke(
        UrlGeneratorInterface $urlGenerator,
        #[Autowire(param: 'api_v2.issuer')]
        string                $issuer,
    ): JsonResponse {
        $metadata = $urlGenerator->generate('api_v2_resource_metadata', [], UrlGeneratorInterface::ABSOLUTE_URL);

        return new JsonResponse([
            'resource'                 => str_replace(ApiPath::RESOURCE_METADATA, ApiPath::PREFIX, $metadata),
            'authorization_servers'    => [$issuer],
            'scopes_supported'         => ApiScope::ALL,
            'bearer_methods_supported' => ['header'],
        ]);
    }
}
