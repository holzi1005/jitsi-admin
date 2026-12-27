<?php

namespace App\Tests\API\V2;

use App\Api\V2\Security\ApiScope;
use App\Api\V2\Security\RequiresScope;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\RouterInterface;

/**
 * Who may do what. A new route has to be added here, otherwise testEveryRouteIsCovered() fails.
 */
class AccessMatrixTest extends ApiV2TestCase
{
    private const string ROOM = '/conferences/{room}';
    private const string BEN  = '/conferences/{room}/participants/{ben}';

    /**
     * Route => method, path, body, scope and the expected status for:
     * organizer, deputy (conference created by a deputy), deputy (conference created by the manager), participant, stranger
     */
    private const array MATRIX = [
        'api_v2_me'                 => ['GET', '/me', null, null, [200, 200, 200, 200, 200]],
        'api_v2_me_delegations'     => ['GET', '/me/delegations', null, ApiScope::CONFERENCES_READ, [200, 200, 200, 200, 200]],
        'api_v2_servers'            => ['GET', '/servers', null, ApiScope::SERVERS_READ, [200, 200, 200, 200, 200]],
        'api_v2_conferences'        => ['GET', '/conferences', null, ApiScope::CONFERENCES_READ, [200, 200, 200, 200, 200]],
        'api_v2_conference'         => ['GET', self::ROOM, null, ApiScope::CONFERENCES_READ, [200, 200, 200, 200, 404]],
        // The server belongs to the organizer only
        'api_v2_conference_create'  => ['POST', '/conferences', ['name' => 'New', 'start' => '2037-01-01T10:00:00Z', 'durationMinutes' => 60, 'serverId' => '{server}'], ApiScope::CONFERENCES_WRITE, [201, 422, 422, 422, 422]],
        'api_v2_conference_update'  => ['PATCH', self::ROOM, ['name' => 'Changed'], ApiScope::CONFERENCES_WRITE, [200, 200, 403, 403, 404]],
        'api_v2_conference_delete'  => ['DELETE', self::ROOM, null, ApiScope::CONFERENCES_WRITE, [204, 204, 403, 403, 404]],
        'api_v2_participants'       => ['GET', self::ROOM . '/participants', null, ApiScope::PARTICIPANTS_READ, [200, 200, 200, 200, 404]],
        'api_v2_participants_add'   => ['POST', self::ROOM . '/participants', ['emails' => ['new@example.org']], ApiScope::PARTICIPANTS_WRITE, [200, 200, 403, 403, 404]],
        'api_v2_participant_update' => ['PATCH', self::BEN, ['moderator' => true], ApiScope::PARTICIPANTS_WRITE, [200, 200, 403, 403, 404]],
        'api_v2_participant_remove' => ['DELETE', self::BEN, null, ApiScope::PARTICIPANTS_WRITE, [204, 204, 403, 403, 404]],
    ];

    private const array ROLES = ['organizer', 'deputy', 'deputy without rights', 'participant', 'stranger'];

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function cases(): iterable
    {
        foreach (array_keys(self::MATRIX) as $route) {
            foreach (self::ROLES as $role => $name) {
                yield $route . ' as ' . $name => [$route, $role];
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function routes(): iterable
    {
        foreach (array_keys(self::MATRIX) as $route) {
            yield $route => [$route];
        }
    }

    #[DataProvider('cases')]
    public function testRole(string $route, int $role): void
    {
        [$path, $body, $people, $room] = $this->prepare($route, $role);
        $this->asUser($people[$role])->call(self::MATRIX[$route][0], $path, $body);

        $expected = self::MATRIX[$route][4][$role];
        $this->assertStatus($expected);
        if ($expected >= 400) {
            $room = $this->reload($room);
            self::assertSame('Example conference', $room->getName());
            self::assertNotNull($room->getModerator());
            self::assertCount(3, $room->getUser());
            self::assertNotContains(true, $room->getUserAttributes()->map(static fn($attribute) => $attribute->getModerator())->toArray());
        }
    }

    #[DataProvider('routes')]
    public function testWithoutToken(string $route): void
    {
        [$path, $body] = $this->prepare($route, 0);
        $this->withToken(null)->call(self::MATRIX[$route][0], $path, $body);

        $this->assertProblem(401, 'token_missing');
    }

    #[DataProvider('routes')]
    public function testWithoutScope(string $route): void
    {
        [$path, $body, $people] = $this->prepare($route, 0);
        $scope                  = self::MATRIX[$route][3];
        $this->asUser($people[0], array_values(array_diff(ApiScope::ALL, [$scope])))->call(self::MATRIX[$route][0], $path, $body);

        if ($scope === null) {
            $this->assertStatus(200);
            return;
        }
        $this->assertProblem(403, 'insufficient_scope');
        self::assertStringContainsString(
            'error="insufficient_scope", scope="' . $scope . '"',
            (string)$this->client->getResponse()->headers->get('WWW-Authenticate')
        );
    }

    public function testEveryRouteIsCovered(): void
    {
        $covered = [];
        foreach (static::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            $controller = $route->getDefault('_controller');
            $isApi      = is_string($controller) && str_starts_with($controller, 'App\\Api\\V2\\Controller\\');
            self::assertSame(
                $isApi && $name !== 'api_v2_resource_metadata',
                str_starts_with($route->getPath(), '/api/v2'),
                $name . ' has to be below /api/v2, only there the firewall for tokens applies'
            );
            if (!$isApi || $name === 'api_v2_resource_metadata') {
                continue;
            }

            [$class, $method] = explode('::', $controller);
            $attributes       = new \ReflectionMethod($class, $method)->getAttributes(RequiresScope::class);
            self::assertCount(1, $attributes, $name . ' does not declare a scope');
            self::assertArrayHasKey($name, self::MATRIX);
            self::assertSame(self::MATRIX[$name][3], $attributes[0]->newInstance()->scope, $name);
            $covered[] = $name;
        }

        self::assertEqualsCanonicalizing(array_keys(self::MATRIX), $covered);
    }

    /**
     * @return array{string, array<string, mixed>|null, array<int, \App\Entity\User>, \App\Entity\Rooms}
     */
    private function prepare(string $route, int $role): array
    {
        $organizer = $this->createUser('organizer', 'Olga');
        $deputy    = $this->createUser('deputy', 'Dora');
        $anna      = $this->createUser('anna', 'Anna');
        $ben       = $this->createUser('ben', 'Ben');
        $stranger  = $this->createUser('stranger', 'Sam');
        $server    = $this->createServer($organizer);
        $this->makeDeputy($deputy, $organizer);
        $room = $this->createRoom($organizer, $server, [$anna, $ben], creator: $role === 1 ? $deputy : $organizer);

        $path = strtr(self::MATRIX[$route][1], ['{room}' => (string)$room->getUidReal(), '{ben}' => $ben->getApiId()]);
        $body = self::MATRIX[$route][2];
        if (isset($body['serverId'])) {
            $body['serverId'] = $server->getId();
        }

        return [$path, $body, [$organizer, $deputy, $deputy, $anna, $stranger], $room];
    }
}
