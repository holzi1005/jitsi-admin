<?php

namespace App\Tests\API\V2;

use App\Api\V2\Security\ApiScope;
use App\Entity\Deputy;
use App\Entity\Repeat;
use App\Entity\Rooms;
use App\Entity\Server;
use App\Entity\User;
use App\Enums\RepeatTypeEnum;
use App\Helper\UidGeneratorHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

abstract class ApiV2TestCase extends WebTestCase
{
    protected KernelBrowser $client;
    /** @var array<string, string> */
    private array $headers = [];
    /** @var array<string, string> */
    private array $environment = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
    }

    protected function tearDown(): void
    {
        foreach ($this->environment as $name => $value) {
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
        parent::tearDown();
    }

    /**
     * @param array<string, string> $values
     */
    protected function setEnvironment(array $values): void
    {
        foreach ($values as $name => $value) {
            $this->environment[$name] = $_ENV[$name];
            $_ENV[$name]              = $_SERVER[$name] = $value;
        }
        static::ensureKernelShutdown();
        $this->client = static::createClient();
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * @param list<string> $scopes
     * @param array<string, mixed> $claims overwrites single claims, null removes one
     */
    protected function asUser(User $user, array $scopes = ApiScope::ALL, array $claims = []): static
    {
        return $this->withToken(TestIdentityProvider::sign(self::claims((string)$user->getKeycloakId(), $scopes, $claims)));
    }

    protected function withToken(?string $token): static
    {
        $this->headers = $token !== null ? ['HTTP_AUTHORIZATION' => 'Bearer ' . $token] : [];

        return $this;
    }

    /**
     * @param list<string> $scopes
     * @param array<string, mixed> $overwrite
     * @return array<string, mixed>
     */
    protected static function claims(string $subject, array $scopes = ApiScope::ALL, array $overwrite = []): array
    {
        return array_filter(
            array_merge(
                [
                'iss'   => TestIdentityProvider::ISSUER,
                'aud'   => 'meetling-api',
                'sub'   => $subject,
                'typ'   => 'Bearer',
                'azp'   => 'test-client',
                'scope' => implode(' ', ['openid', ...$scopes]),
                'iat'   => time() - 5,
                'exp'   => time() + 300,
                ],
                $overwrite
            ),
            static fn(mixed $value): bool => $value !== null
        );
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $headers
     */
    protected function call(string $method, string $path, ?array $body = null, array $headers = []): Response
    {
        $server = $this->headers + ['CONTENT_TYPE' => 'application/json'];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(strtr($name, '-', '_'))] = $value;
        }
        $content = $body === null ? null : ($body === [] ? '{}' : (string)json_encode($body));
        // The request shall read everything from the database, as it does in production
        $this->em()->clear();
        $this->client->request($method, '/api/v2' . $path, [], [], $server, $content);

        $response = $this->client->getResponse();
        OpenApiContract::assertDescribed($this->client->getRequest(), $response);

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    protected function json(): array
    {
        return json_decode((string)$this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    protected function assertProblem(int $status, string $code): void
    {
        $response = $this->client->getResponse();
        self::assertSame($status, $response->getStatusCode(), (string)$response->getContent());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame($code, $this->json()['code']);
        self::assertSame($status, $this->json()['status']);
    }

    protected function assertStatus(int $status): void
    {
        self::assertSame($status, $this->client->getResponse()->getStatusCode(), (string)$this->client->getResponse()->getContent());
    }

    protected function createUser(string $name, ?string $firstName = null): User
    {
        $user = new User();
        $user->setEmail($name . '@example.org');
        $user->setUsername($name . '@example.org');
        $user->setFirstName($firstName);
        $user->setLastName($firstName !== null ? 'Example' : null);
        $user->setKeycloakId(UidGeneratorHelper::generate());
        $user->setUid(UidGeneratorHelper::generate());
        $user->setCreatedAt(new \DateTimeImmutable());
        $user->setTimeZone('Europe/Berlin');
        $this->em()->persist($user);
        $this->em()->flush();

        return $user;
    }

    protected function createServer(User $user, string $name = 'Example server'): Server
    {
        $server = new Server();
        $server->setUrl('meet.example.org');
        $server->setSlug('example');
        $server->setServerName($name);
        $server->setAppId('id');
        $server->setAppSecret('server-app-secret-that-stays-inside');
        $server->setApiKey('server-api-key-that-stays-inside');
        $server->setJwtModeratorPosition(0);
        $server->setAdministrator($user);
        $server->addUser($user);
        $this->em()->persist($server);
        $this->em()->flush();

        return $server;
    }

    /**
     * @param list<User> $participants
     */
    protected function createRoom(
        User    $organizer,
        Server  $server,
        array   $participants = [],
        string  $start = '+1 day',
        string  $timeZone = 'Europe/Berlin',
        ?User   $creator = null,
        ?string $type = null
    ): Rooms {
        $room = new Rooms();
        $room->setName('Example conference');
        $room->setModerator($organizer);
        $room->setCreator($creator ?? $organizer);
        $room->setServer($server);
        $room->setDuration(60);
        $room->setSequence(0);
        $room->setUid(UidGeneratorHelper::generate());
        $room->setUidReal(UidGeneratorHelper::generate());
        $room->setTimeZone($timeZone);
        if ($type !== 'persistent') {
            $date = new \DateTimeImmutable($start)->setTimezone(new \DateTimeZone($timeZone));
            $room->setStart($date);
            $room->setEnddate($date->modify('+60 minutes'));
        }
        $room->setPersistantRoom($type === 'persistent');
        $room->setScheduleMeeting($type === 'poll');
        foreach ([$organizer, ...$participants] as $participant) {
            $room->addUser($participant);
        }
        if ($type === 'series') {
            $repeat = new Repeat();
            $repeat->setPrototyp($room);
            $repeat->setStartDate(new \DateTimeImmutable());
            $repeat->setRepetation(1);
            $repeat->setRepeatType(RepeatTypeEnum::DAILY);
            $room->setRepeater($repeat);
            $this->em()->persist($repeat);
        }
        $this->em()->persist($room);
        $this->em()->flush();

        return $room;
    }

    protected function makeDeputy(User $deputy, User $manager): Deputy
    {
        $relation = new Deputy();
        $relation->setDeputy($deputy)->setManager($manager)->setIsFromLdap(false)->setCreatedAt(new \DateTimeImmutable());
        $this->em()->persist($relation);
        $this->em()->flush();

        return $relation;
    }

    protected function reload(Rooms $room): Rooms
    {
        $this->em()->clear();

        return $this->em()->getRepository(Rooms::class)->find($room->getId());
    }
}
