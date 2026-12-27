<?php

namespace App\Api\V2\OpenApi;

use App\Api\V2\Security\RequiresScope;
use Nelmio\ApiDocBundle\OpenApiPhp\Util;
use Nelmio\ApiDocBundle\RouteDescriber\RouteDescriberInterface;
use OpenApi\Annotations as OA;
use OpenApi\Generator;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Routing\Route;

/**
 * Adds to every operation what is the same everywhere: the required scope and the common errors.
 */
#[AutoconfigureTag('nelmio_api_doc.route_describer', ['priority' => -500])]
class AccessDescriber implements RouteDescriberInterface
{
    public function describe(OA\OpenApi $api, Route $route, \ReflectionMethod $reflectionMethod): void
    {
        $attribute = ($reflectionMethod->getAttributes(RequiresScope::class)[0] ?? null)?->newInstance();
        if ($attribute === null) {
            return;
        }

        $path = Util::getPath($api, $route->getPath());
        foreach ($route->getMethods() as $method) {
            $operation = Util::getOperation($path, strtolower($method));

            $description            = $operation->description === Generator::UNDEFINED ? '' : $operation->description . "\n\n";
            $operation->description = $description . ($attribute->scope === null
                ? 'Needs no scope, any valid token is enough.'
                : 'Scope: `' . $attribute->scope . '`');

            $responses = ['401' => 'Unauthorized', '403' => 'Forbidden', '429' => 'TooManyRequests'];
            if (str_contains($route->getPath(), '{')) {
                $responses['404'] = 'NotFound';
            }
            if ($method === 'POST' || $method === 'PATCH' || $route->getPath() === '/api/v2/conferences') {
                $responses['422'] = 'ValidationFailed';
            }
            $responses['default'] = 'Problem';
            foreach ($responses as $status => $name) {
                Util::getIndexedCollectionItem($operation, OA\Response::class, (string)$status)->ref = '#/components/responses/' . $name;
            }
        }
    }
}
