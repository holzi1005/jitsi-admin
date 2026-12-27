<?php

namespace App\Tests\API\V2;

use App\Entity\Rooms;
use App\Entity\Server;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

class OpenApiTest extends ApiV2TestCase
{
    public function testDescriptionIsUpToDate(): void
    {
        $command = new CommandTester((new Application(static::$kernel))->find('nelmio:apidoc:dump'));
        $command->execute(['--format' => 'json']);

        self::assertJsonStringEqualsJsonString(
            $command->getDisplay(),
            (string)file_get_contents(OpenApiContract::FILE),
            'Run: php bin/console nelmio:apidoc:dump --format=json --env=test > docs/api/v2/openapi.json'
        );
    }

    /**
     * The user knows all of these values from the database, none of them may appear in any response.
     */
    public function testResponsesContainNoInternalValues(): void
    {
        $anna   = $this->createUser('anna', 'Anna');
        $ben    = $this->createUser('ben', 'Ben');
        $server = $this->createServer($anna);
        $room   = $this->createRoom($anna, $server, [$ben]);
        $this->makeDeputy($anna, $ben);
        $secrets = $this->getInternalValues($anna, $ben, $server, $room);

        $path = '/conferences/' . $room->getUidReal();
        $calls = [
            ['GET', '/me', null],
            ['GET', '/me/delegations', null],
            ['GET', '/servers', null],
            ['GET', '/conferences', null],
            ['GET', $path, null],
            ['GET', $path . '/participants', null],
            ['PATCH', $path, ['name' => 'Changed']],
            ['POST', $path . '/participants', ['emails' => ['ben@example.org']]],
            ['PATCH', $path . '/participants/' . $ben->getApiId(), ['moderator' => true]],
        ];
        foreach ($calls as [$method, $address, $body]) {
            $response = $this->asUser($anna)->call($method, $address, $body);
            $this->assertStatus(200);
            foreach ($secrets as $name => $secret) {
                self::assertStringNotContainsString($secret, $response->getContent() . $response->headers, "$method $address contains $name");
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function getInternalValues(User $anna, User $ben, Server $server, Rooms $room): array
    {
        return [
            'uid of the user'            => (string)$anna->getUid(),
            'uid of the participant'     => (string)$ben->getUid(),
            'Keycloak id'                => (string)$anna->getKeycloakId(),
            'Keycloak id of participant' => (string)$ben->getKeycloakId(),
            'secret of the server'       => (string)$server->getAppSecret(),
            'API key of the server'      => (string)$server->getApiKey(),
            'address of the server'      => (string)$server->getUrl(),
            'uid of the conference'      => (string)$room->getUid(),
        ];
    }
}
