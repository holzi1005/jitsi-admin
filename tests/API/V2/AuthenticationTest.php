<?php

namespace App\Tests\API\V2;

use App\Entity\User;
use Jose\Component\KeyManagement\JWKFactory;
use PHPUnit\Framework\Attributes\DataProvider;

class AuthenticationTest extends ApiV2TestCase
{
    public function testValidTokenSelectsTheUserBySubject(): void
    {
        $user = $this->createUser('anna', 'Anna');
        $this->asUser($user)->call('GET', '/me');

        $this->assertStatus(200);
        self::assertSame($user->getApiId(), $this->json()['id']);
        self::assertSame('anna@example.org', $this->json()['email']);
        self::assertNotEmpty($this->client->getResponse()->headers->get('X-Request-Id'));
        self::assertStringContainsString('no-store', (string)$this->client->getResponse()->headers->get('Cache-Control'));
        self::assertNull($this->client->getCookieJar()->get('MOCKSESSID'), 'The API does not start a session');
    }

    public function testMissingTokenLeadsToTheAuthorizationServer(): void
    {
        $this->call('GET', '/me');

        $this->assertProblem(401, 'token_missing');
        $challenge = (string)$this->client->getResponse()->headers->get('WWW-Authenticate');
        self::assertStringContainsString('resource_metadata="http://localhost/.well-known/oauth-protected-resource/api/v2"', $challenge);

        $this->client->request('GET', '/.well-known/oauth-protected-resource/api/v2');
        $this->assertStatus(200);
        self::assertSame([TestIdentityProvider::ISSUER], $this->json()['authorization_servers']);
        self::assertSame('http://localhost/api/v2', $this->json()['resource']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidClaims(): iterable
    {
        yield 'expired' => [['exp' => time() - 10]];
        yield 'not valid yet' => [['nbf' => time() + 100]];
        yield 'issued in the future' => [['iat' => time() + 100]];
        yield 'other audience' => [['aud' => 'jitsiadmin']];
        yield 'other audiences' => [['aud' => ['account', 'jitsiadmin']]];
        yield 'other issuer' => [['iss' => 'https://keycloak.example.org/realms/other']];
        yield 'no expiry' => [['exp' => null]];
        yield 'no audience' => [['aud' => null]];
        yield 'no issuer' => [['iss' => null]];
        yield 'no issue date' => [['iat' => null]];
        yield 'no subject' => [['sub' => null]];
        yield 'ID token' => [['typ' => 'ID']];
        yield 'refresh token' => [['typ' => 'Refresh']];
    }

    /**
     * @param array<string, mixed> $claims
     */
    #[DataProvider('invalidClaims')]
    public function testInvalidClaimsAreRejected(array $claims): void
    {
        $this->asUser($this->createUser('anna'), claims: $claims)->call('GET', '/me');

        $this->assertProblem(401, 'invalid_token');
        self::assertStringContainsString('error="invalid_token"', (string)$this->client->getResponse()->headers->get('WWW-Authenticate'));
    }

    public function testForeignSignaturesAreRejected(): void
    {
        $claims = self::claims((string)$this->createUser('anna')->getKeycloakId());

        $this->withToken(TestIdentityProvider::sign($claims, TestIdentityProvider::newKey()))->call('GET', '/me');
        $this->assertProblem(401, 'invalid_token');

        // The public key used as shared secret
        $secret = JWKFactory::createFromSecret((string)json_encode(TestIdentityProvider::key()->toPublic()), ['alg' => 'HS256']);
        $this->withToken(TestIdentityProvider::sign($claims, $secret, 'HS256'))->call('GET', '/me');
        $this->assertProblem(401, 'invalid_token');

        $encode = static fn(array $data): string => rtrim(strtr(base64_encode((string)json_encode($data)), '+/', '-_'), '=');
        $this->withToken($encode(['alg' => 'none']) . '.' . $encode($claims) . '.')->call('GET', '/me');
        $this->assertProblem(401, 'invalid_token');
    }

    public function testKeysOfTheOldApiAndSessionsAreRejected(): void
    {
        $this->withToken('TestApi')->call('GET', '/me');
        $this->assertProblem(401, 'invalid_token');

        $this->withToken(null);
        $this->client->loginUser($this->createUser('anna'), 'main');
        $this->call('GET', '/me');
        $this->assertProblem(401, 'token_missing');
    }

    public function testTokenInTheUrlIsIgnored(): void
    {
        $token = TestIdentityProvider::sign(self::claims((string)$this->createUser('anna')->getKeycloakId()));
        $this->call('GET', '/me?access_token=' . $token);

        $this->assertProblem(401, 'token_missing');
    }

    public function testUnknownUserIsNeitherCreatedNorFoundByEmail(): void
    {
        $this->createUser('anna');
        $count = $this->em()->getRepository(User::class)->count([]);
        $token = TestIdentityProvider::sign(
            self::claims(
                '00000000-0000-4000-8000-000000000000',
                overwrite: [
                'email'              => 'anna@example.org',
                'preferred_username' => 'anna@example.org',
                ]
            )
        );
        $this->withToken($token)->call('GET', '/me');

        $this->assertProblem(403, 'user_not_linked');
        self::assertSame($count, $this->em()->getRepository(User::class)->count([]));
    }

    public function testAmbiguousSubjectIsRejected(): void
    {
        $anna = $this->createUser('anna');
        $ben  = $this->createUser('ben');
        $ben->setKeycloakId($anna->getKeycloakId());
        $this->em()->flush();
        $this->asUser($anna)->call('GET', '/me');

        $this->assertProblem(403, 'user_not_linked');
    }

    public function testServiceAccountIsRejected(): void
    {
        $this->asUser($this->createUser('anna'), claims: ['preferred_username' => 'service-account-tool'])->call('GET', '/me');

        $this->assertProblem(403, 'service_account_not_allowed');
    }

    public function testSwitchUserHasNoEffect(): void
    {
        $admin = $this->createUser('admin');
        $anna  = $this->createUser('anna');
        $this->asUser($admin)->call('GET', '/me?_switch_user=' . $anna->getKeycloakId());

        $this->assertStatus(200);
        self::assertSame($admin->getApiId(), $this->json()['id']);
    }

    public function testCallDoesNotChangeTheOnlineStatus(): void
    {
        $user = $this->createUser('anna');
        $user->setOnlineStatus(0);
        $this->em()->flush();
        $this->asUser($user)->call('GET', '/me');

        $this->em()->clear();
        self::assertSame(0, $this->em()->getRepository(User::class)->find($user->getId())->getOnlineStatus());
    }

    public function testUsersDoNotMixInOneProcess(): void
    {
        $this->client->disableReboot();
        $anna = $this->createUser('anna');
        $ben  = $this->createUser('ben');

        foreach ([$anna, $ben, $anna] as $user) {
            $this->asUser($user)->call('GET', '/me');
            self::assertSame($user->getApiId(), $this->json()['id']);
        }
        $this->withToken(null)->call('GET', '/me');
        $this->assertProblem(401, 'token_missing');
    }
}
