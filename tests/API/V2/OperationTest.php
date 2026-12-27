<?php

namespace App\Tests\API\V2;

use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;

/**
 * Switching the API on and off, limits, protocol and CORS.
 */
class OperationTest extends ApiV2TestCase
{
    public function testDisabledApiDoesNotExist(): void
    {
        $this->setEnvironment(['API_V2_ENABLED' => '0']);
        $this->asUser($this->createUser('anna'));
        foreach (['/me', '/conferences', '/something'] as $path) {
            $this->call('GET', $path);
            $this->assertStatus(404);
        }
        $this->client->request('GET', '/.well-known/oauth-protected-resource/api/v2');
        $this->assertStatus(404);
    }

    public function testReadLimitCountsPerUserAndClient(): void
    {
        $this->setEnvironment(['API_V2_LIMIT_READ_PER_MINUTE' => '2']);
        $anna = $this->createUser('anna');
        $ben  = $this->createUser('ben');

        foreach ([200, 200, 429] as $status) {
            $this->asUser($anna)->call('GET', '/me');
            $this->assertStatus($status);
        }
        $this->assertProblem(429, 'rate_limited');
        self::assertGreaterThan(0, (int)$this->client->getResponse()->headers->get('Retry-After'));

        $this->asUser($ben)->call('GET', '/me');
        $this->assertStatus(200);
        $this->asUser($anna, claims: ['azp' => 'other-client'])->call('GET', '/me');
        $this->assertStatus(200);
    }

    public function testWriteLimitIsSeparate(): void
    {
        $this->setEnvironment(['API_V2_LIMIT_WRITE_PER_MINUTE' => '1']);
        $anna = $this->createUser('anna');
        $room = $this->createRoom($anna, $this->createServer($anna));
        $path = '/conferences/' . $room->getUidReal();

        $this->asUser($anna)->call('PATCH', $path, []);
        $this->assertStatus(200);
        $this->call('PATCH', $path, []);
        $this->assertProblem(429, 'rate_limited');
        $this->call('GET', $path);
        $this->assertStatus(200);
    }

    public function testInvitationLimitCountsPeople(): void
    {
        $this->setEnvironment(['API_V2_LIMIT_INVITATIONS_PER_HOUR' => '2']);
        $anna = $this->createUser('anna');
        $room = $this->createRoom($anna, $this->createServer($anna));
        foreach (['p1', 'p2', 'p3'] as $name) {
            $this->createUser($name);
        }
        $path = '/conferences/' . $room->getUidReal() . '/participants';

        $this->asUser($anna)->call('POST', $path, ['emails' => ['p1@example.org', 'p2@example.org', 'p3@example.org']]);
        $this->assertProblem(429, 'rate_limited');
        $this->assertEmailCount(0);
        $this->call('POST', $path, ['emails' => ['p1@example.org', 'p2@example.org']]);
        $this->assertStatus(200);
        $this->call('POST', $path, ['emails' => ['p1@example.org']]);
        $this->assertStatus(200);
        $this->call('POST', $path, ['emails' => ['p3@example.org']]);
        $this->assertProblem(429, 'rate_limited');
    }

    public function testLogNamesPeopleByIdOnly(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<array<string, mixed>> */
            public array $entries = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->entries[] = $context;
            }
        };
        $this->client->disableReboot();
        static::getContainer()->set('monolog.logger.api', $logger);

        $manager = $this->createUser('manager');
        $deputy  = $this->createUser('deputy');
        $server  = $this->createServer($deputy);
        $this->makeDeputy($deputy, $manager);
        $this->asUser($deputy)->call(
            'POST',
            '/conferences',
            [
            'name'            => 'Secret topic',
            'start'           => '2030-01-31T14:00:00+01:00',
            'durationMinutes' => 60,
            'serverId'        => $server->getId(),
            'onBehalfOf'      => $manager->getApiId(),
            ]
        );
        $this->assertStatus(201);
        $id = $this->json()['id'];
        $this->call('POST', '/conferences/' . $id . '/participants', ['emails' => ['manager@example.org']]);
        $this->call('GET', '/me?access_token=token-in-the-url');
        $this->withToken('broken-token')->call('GET', '/me');

        self::assertCount(4, $logger->entries);
        self::assertSame($deputy->getApiId(), $logger->entries[0]['user']);
        self::assertSame($manager->getApiId(), $logger->entries[0]['on_behalf_of']);
        self::assertSame($id, $logger->entries[0]['conference_id']);
        self::assertSame('test-client', $logger->entries[0]['client']);
        self::assertSame($manager->getApiId(), $logger->entries[1]['on_behalf_of']);
        self::assertSame(401, $logger->entries[3]['status']);
        self::assertNull($logger->entries[3]['user']);
        $log = (string)json_encode($logger->entries);
        foreach (['example.org', 'Secret topic', 'token', 'eyJ', (string)$deputy->getKeycloakId(), (string)$deputy->getUid()] as $secret) {
            self::assertStringNotContainsString($secret, $log);
        }
    }

    public function testLargeBodiesAreRefused(): void
    {
        $this->asUser($this->createUser('anna'))->call('POST', '/conferences', ['name' => str_repeat('a', 300_000)]);

        $this->assertProblem(413, 'payload_too_large');
    }

    public function testUnknownAddressesAnswerWithAProblem(): void
    {
        $this->asUser($this->createUser('anna'))->call('GET', '/nothing');
        $this->assertProblem(404, 'not_found');
        $this->call('PUT', '/me');
        $this->assertProblem(405, 'bad_request');
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function origins(): iterable
    {
        yield 'nothing set' => ['(?!)', false];
        yield 'origin allowed' => ['^https://app\.example\.org$', true];
        yield 'other origin allowed' => ['^https://other\.example\.org$', false];
    }

    #[DataProvider('origins')]
    public function testBrowserAppsNeedAnAllowedOrigin(string $allowed, bool $expected): void
    {
        $this->setEnvironment(['API_V2_CORS_ALLOW_ORIGIN' => $allowed]);
        $this->client->request(
            'OPTIONS',
            '/api/v2/me',
            [],
            [],
            [
            'HTTP_ORIGIN'                         => 'https://app.example.org',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD'  => 'GET',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization',
            ]
        );

        self::assertSame(
            $expected ? 'https://app.example.org' : null,
            $this->client->getResponse()->headers->get('Access-Control-Allow-Origin')
        );
        self::assertFalse($this->client->getResponse()->headers->has('Access-Control-Allow-Credentials'));
    }
}
