<?php

namespace App\Api\V2\Security;

/**
 * Client scopes in Keycloak that grant access to a part of the API.
 */
final class ApiScope
{
    public const string CONFERENCES_READ   = 'meetling:conferences:read';
    public const string CONFERENCES_WRITE  = 'meetling:conferences:write';
    public const string PARTICIPANTS_READ  = 'meetling:participants:read';
    public const string PARTICIPANTS_WRITE = 'meetling:participants:write';
    public const string SERVERS_READ       = 'meetling:servers:read';

    public const array ALL = [
        self::CONFERENCES_READ,
        self::CONFERENCES_WRITE,
        self::PARTICIPANTS_READ,
        self::PARTICIPANTS_WRITE,
        self::SERVERS_READ,
    ];
}
