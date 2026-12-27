<?php

namespace App\Api\V2;

use Symfony\Component\HttpFoundation\Request;

final class ApiPath
{
    public const string PREFIX            = '/api/v2';
    public const string RESOURCE_METADATA = '/.well-known/oauth-protected-resource/api/v2';

    /**
     * Has to match the pattern of the firewall "api_v2".
     */
    public static function matches(Request $request): bool
    {
        $path = rawurldecode($request->getPathInfo());

        return $path === self::PREFIX || str_starts_with($path, self::PREFIX . '/');
    }
}
