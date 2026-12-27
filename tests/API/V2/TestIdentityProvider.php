<?php

namespace App\Tests\API\V2;

use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\Algorithm\HS256;
use Jose\Component\Signature\Algorithm\RS256;
use Jose\Component\Signature\JWSBuilder;
use Jose\Component\Signature\Serializer\CompactSerializer;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * Stands in for the keys of Keycloak. The tokens are signed for real with a key made for this test run, so the
 * whole verification takes place. Only the download of the public key is left out.
 */
final class TestIdentityProvider extends ArrayAdapter
{
    public const string ISSUER = 'https://keycloak.example.org/realms/test';

    private static ?JWK $key = null;

    public function get(string $key, callable $callback, ?float $beta = null, ?array &$metadata = null): mixed
    {
        return [self::key()->toPublic()->all()];
    }

    /**
     * @param array<string, mixed> $claims
     */
    public static function sign(array $claims, ?JWK $key = null, string $algorithm = 'RS256'): string
    {
        $jws = (new JWSBuilder(new AlgorithmManager([new RS256(), new HS256()])))
            ->create()
            ->withPayload((string)json_encode($claims))
            ->addSignature($key ?? self::key(), ['alg' => $algorithm, 'typ' => 'JWT'])
            ->build();

        return (new CompactSerializer())->serialize($jws, 0);
    }

    public static function newKey(): JWK
    {
        return JWKFactory::createRSAKey(2048, ['use' => 'sig', 'alg' => 'RS256', 'kid' => 'test']);
    }

    public static function key(): JWK
    {
        return self::$key ??= self::newKey();
    }
}
