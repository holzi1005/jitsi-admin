<?php

namespace App\Tests\API\V2;

use App\Api\V2\Dto\CreateConferenceInput;
use App\Entity\Rooms;
use App\Entity\User;
use App\Service\RoomGeneratorService;
use PHPUnit\Framework\Attributes\DataProvider;

class ConferenceTest extends ApiV2TestCase
{
    /**
     * @param array<string, mixed> $overwrite
     * @return array<string, mixed>
     */
    private function input(int $serverId, array $overwrite = []): array
    {
        return array_merge(
            [
            'name'            => 'Weekly meeting',
            'start'           => '2030-01-31T14:00:00+01:00',
            'durationMinutes' => 45,
            'serverId'        => $serverId,
            ],
            $overwrite
        );
    }

    public function testCreateUsesTheDefaultsOfTheWebInterface(): void
    {
        $anna   = $this->createUser('anna', 'Anna');
        $server = $this->createServer($anna);
        $this->asUser($anna)->call('POST', '/conferences', $this->input((int)$server->getId(), ['agenda' => 'Budget']));

        $this->assertStatus(201);
        $this->assertEmailCount(1);
        $this->assertEmailAddressContains($this->getMailerMessage(), 'To', 'anna@example.org');
        $body = $this->json();
        self::assertSame('http://localhost/api/v2/conferences/' . $body['id'], 'http://localhost' . $this->client->getResponse()->headers->get('Location'));
        self::assertSame('2030-01-31T14:00:00+01:00', $body['start']);
        self::assertSame('2030-01-31T14:45:00+01:00', $body['end']);
        self::assertSame('Budget', $body['agenda']);
        self::assertSame('meeting', $body['type']);
        self::assertSame(['edit' => true, 'delete' => true, 'viewParticipants' => true, 'manageParticipants' => true], $body['permissions']);
        self::assertSame($anna->getApiId(), $body['organizer']['id']);

        $room     = $this->em()->getRepository(Rooms::class)->findOneBy(['uidReal' => $body['id']]);
        $defaults = static::getContainer()->get(RoomGeneratorService::class)->createRoom($room->getModerator(), $room->getServer());
        self::assertSame($defaults->getLobby(), $room->getLobby());
        self::assertSame($defaults->getOnlyRegisteredUsers(), $room->getOnlyRegisteredUsers());
        self::assertSame($defaults->getDissallowScreenshareGlobal(), $room->getDissallowScreenshareGlobal());
        self::assertSame($defaults->getPublic(), $room->getPublic());
        self::assertSame($anna->getApiId(), $room->getCreator()->getApiId());
        self::assertCount(1, $room->getUser());
        self::assertNotNull($room->getCallerRoom());
    }

    public function testStartIsStoredInTheTimeZoneOfTheConference(): void
    {
        $anna   = $this->createUser('anna');
        $server = $this->createServer($anna);
        // One hour before and one hour after the change to summer time in New York
        foreach (['2030-03-10T06:30:00Z' => '01:30:00-05:00', '2030-03-10T07:30:00Z' => '03:30:00-04:00'] as $start => $local) {
            $this->asUser($anna)->call('POST', '/conferences', $this->input((int)$server->getId(), ['start' => $start, 'timeZone' => 'America/New_York']));

            $this->assertStatus(201);
            self::assertSame('2030-03-10T' . $local, $this->json()['start']);
            self::assertSame('America/New_York', $this->json()['timeZone']);
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidInput(): iterable
    {
        yield 'empty name' => [['name' => '  '], 'name'];
        yield 'long name' => [['name' => str_repeat('a', 256)], 'name'];
        yield 'name missing' => [['name' => null], 'name'];
        yield 'start without offset' => [['start' => '2030-01-31T14:00:00'], 'start'];
        yield 'day does not exist' => [['start' => '2030-02-31T14:00:00Z'], 'start'];
        yield 'relative start' => [['start' => 'tomorrow'], 'start'];
        yield 'start too late for the database' => [['start' => '2099-01-01T10:00:00Z'], 'start'];
        yield 'duration not offered' => [['durationMinutes' => 17], 'durationMinutes'];
        yield 'duration as text' => [['durationMinutes' => 'long'], 'durationMinutes'];
        yield 'unknown time zone' => [['timeZone' => 'Mars/Olympus'], 'timeZone'];
        yield 'unknown field' => [['totalOpenRooms' => true], 'totalOpenRooms'];
        yield 'unknown server' => [['serverId' => 999999999], 'serverId'];
        yield 'organizer is no id' => [['onBehalfOf' => 'boss@example.org'], 'onBehalfOf'];
    }

    /**
     * @param array<string, mixed> $overwrite
     */
    #[DataProvider('invalidInput')]
    public function testInvalidInputNamesTheField(array $overwrite, string $field): void
    {
        $anna   = $this->createUser('anna');
        $server = $this->createServer($anna);
        $this->asUser($anna)->call('POST', '/conferences', $this->input((int)$server->getId(), $overwrite));

        $this->assertStatus(422);
        self::assertSame([$field], array_column($this->json()['errors'], 'field'));
        $this->assertEmailCount(0);
        self::assertSame(0, $this->em()->getRepository(Rooms::class)->count(['server' => $server->getId()]));
    }

    public function testConferenceInThePastIsRefused(): void
    {
        $anna   = $this->createUser('anna');
        $server = $this->createServer($anna);
        $this->asUser($anna)->call('POST', '/conferences', $this->input((int)$server->getId(), ['start' => '2020-01-31T14:00:00Z']));

        $this->assertProblem(422, 'conference_in_past');
    }

    public function testOnlyJsonIsAccepted(): void
    {
        $anna = $this->createUser('anna');
        $this->asUser($anna)->call('POST', '/conferences', null, ['Content-Type' => 'application/json']);
        self::assertGreaterThanOrEqual(400, $this->client->getResponse()->getStatusCode());
        self::assertLessThan(500, $this->client->getResponse()->getStatusCode());

        $token = TestIdentityProvider::sign(self::claims((string)$anna->getKeycloakId()));
        $this->client->request('POST', '/api/v2/conferences', ['name' => 'x'], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
        $this->assertProblem(415, 'bad_request');

        $this->client->request('POST', '/api/v2/conferences', [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'CONTENT_TYPE' => 'application/json'], '{broken');
        $this->assertProblem(400, 'bad_request');
    }

    public function testServerOfSomebodyElseLooksLikeAnUnknownOne(): void
    {
        $anna   = $this->createUser('anna');
        $server = $this->createServer($this->createUser('ben'));
        $this->asUser($anna)->call('POST', '/conferences', $this->input((int)$server->getId()));
        $this->assertProblem(422, 'server_not_available');
        $foreign = $this->json();

        $this->asUser($anna)->call('POST', '/conferences', $this->input(999999999));
        self::assertSame($foreign, $this->json());
    }

    public function testIdempotencyKeyCreatesOneConferenceOnly(): void
    {
        $anna   = $this->createUser('anna');
        $server = $this->createServer($anna);
        $input  = $this->input((int)$server->getId());
        $this->asUser($anna)->call('POST', '/conferences', $input, ['Idempotency-Key' => 'key-1']);
        $this->assertStatus(201);
        $this->assertEmailCount(1);
        $id = $this->json()['id'];

        $this->call('POST', '/conferences', $input, ['Idempotency-Key' => 'key-1']);
        $this->assertStatus(201);
        $this->assertEmailCount(0);
        self::assertSame($id, $this->json()['id']);
        self::assertSame('true', $this->client->getResponse()->headers->get('Idempotency-Replayed'));

        $this->call('POST', '/conferences', ['name' => 'Other'] + $input, ['Idempotency-Key' => 'key-1']);
        $this->assertProblem(422, 'idempotency_key_reused');

        // The key belongs to the user
        $ben     = $this->createUser('ben');
        $servers = $this->createServer($ben);
        $this->asUser($ben)->call('POST', '/conferences', $this->input((int)$servers->getId()), ['Idempotency-Key' => 'key-1']);
        $this->assertStatus(201);
        self::assertNotSame($id, $this->json()['id']);

        $this->asUser($anna)->call('DELETE', '/conferences/' . $id);
        $this->assertStatus(204);
        $this->call('POST', '/conferences', $input, ['Idempotency-Key' => 'key-1']);
        $this->assertProblem(409, 'idempotency_result_gone');
    }

    public function testIdempotencyKeyIsFreeAgainAfterARefusal(): void
    {
        $anna   = $this->createUser('anna');
        $server = $this->createServer($anna);
        $this->asUser($anna)->call('POST', '/conferences', $this->input((int)$server->getId(), ['start' => '2020-01-31T14:00:00Z']), ['Idempotency-Key' => 'key-1']);
        $this->assertStatus(422);

        $this->call('POST', '/conferences', $this->input((int)$server->getId()), ['Idempotency-Key' => 'key-1']);
        $this->assertStatus(201);
    }

    public function testUpdateNotifiesAndChangesTheEtag(): void
    {
        $anna = $this->createUser('anna');
        $ben  = $this->createUser('ben');
        $room = $this->createRoom($anna, $this->createServer($anna), [$ben]);
        $path = '/conferences/' . $room->getUidReal();
        $this->asUser($anna)->call('GET', $path);
        $etag = (string)$this->client->getResponse()->headers->get('ETag');

        $this->call('PATCH', $path, ['start' => '2030-06-01T10:00:00+02:00', 'durationMinutes' => 90], ['If-Match' => $etag]);
        $this->assertStatus(200);
        $this->assertEmailCount(2);
        self::assertSame('2030-06-01T10:00:00+02:00', $this->json()['start']);
        self::assertSame('2030-06-01T11:30:00+02:00', $this->json()['end']);
        self::assertSame('Example conference', $this->json()['name']);
        $newEtag = $this->client->getResponse()->headers->get('ETag');
        self::assertNotSame($etag, $newEtag);

        $this->call('PATCH', $path, ['name' => 'Late'], ['If-Match' => $etag]);
        $this->assertProblem(412, 'precondition_failed');
        $this->call('DELETE', $path, null, ['If-Match' => $etag]);
        $this->assertProblem(412, 'precondition_failed');

        $this->call('GET', $path);
        self::assertSame('Example conference', $this->json()['name']);
        self::assertSame($newEtag, $this->client->getResponse()->headers->get('ETag'));
    }

    public function testUpdateWithoutChangeNotifiesNobody(): void
    {
        $anna = $this->createUser('anna');
        $room = $this->createRoom($anna, $this->createServer($anna));
        foreach ([[], ['name' => 'Example conference', 'durationMinutes' => 60, 'agenda' => null]] as $body) {
            $this->asUser($anna)->call('PATCH', '/conferences/' . $room->getUidReal(), $body);
            $this->assertStatus(200);
            $this->assertEmailCount(0);
        }
        self::assertSame(0, $this->reload($room)->getSequence());
    }

    public function testNewTimeZoneKeepsThePointInTime(): void
    {
        $anna = $this->createUser('anna');
        $room = $this->createRoom($anna, $this->createServer($anna), start: '2030-01-31T14:00:00+01:00');
        $this->asUser($anna)->call('PATCH', '/conferences/' . $room->getUidReal(), ['timeZone' => 'America/New_York']);

        $this->assertStatus(200);
        self::assertSame('2030-01-31T08:00:00-05:00', $this->json()['start']);
    }

    public function testAgendaCanBeRemoved(): void
    {
        $anna = $this->createUser('anna');
        $room = $this->createRoom($anna, $this->createServer($anna));
        $path = '/conferences/' . $room->getUidReal();
        $this->asUser($anna)->call('PATCH', $path, ['agenda' => 'Budget']);
        self::assertSame('Budget', $this->json()['agenda']);
        $this->call('PATCH', $path, ['agenda' => '']);
        self::assertNull($this->json()['agenda']);
    }

    public function testConferenceThatHasStartedKeepsItsName(): void
    {
        $anna = $this->createUser('anna');
        $room = $this->createRoom($anna, $this->createServer($anna), start: '-10 minutes');
        $this->asUser($anna)->call('PATCH', '/conferences/' . $room->getUidReal(), ['name' => 'Changed']);

        $this->assertProblem(409, 'conference_started');
        self::assertSame('Example conference', $this->reload($room)->getName());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function readOnlyTypes(): iterable
    {
        yield 'series' => ['series'];
        yield 'permanent room' => ['persistent'];
        yield 'poll' => ['poll'];
    }

    #[DataProvider('readOnlyTypes')]
    public function testOtherTypesAreReadOnly(string $type): void
    {
        $anna = $this->createUser('anna');
        $ben  = $this->createUser('ben');
        $room = $this->createRoom($anna, $this->createServer($anna), [$ben], type: $type);
        $path = '/conferences/' . $room->getUidReal();

        $this->asUser($anna)->call('GET', $path);
        $this->assertStatus(200);
        self::assertSame($type, $this->json()['type']);
        self::assertFalse($this->json()['permissions']['edit']);

        $calls = [
            ['PATCH', $path, ['name' => 'x']],
            ['DELETE', $path, null],
            ['POST', $path . '/participants', ['emails' => ['new@example.org']]],
            ['DELETE', $path . '/participants/' . $ben->getApiId(), null],
        ];
        foreach ($calls as [$method, $address, $body]) {
            $this->call($method, $address, $body);
            $this->assertProblem(409, 'conference_type_read_only');
        }
    }

    public function testDeleteInformsEverybodyAndHidesTheConference(): void
    {
        $anna = $this->createUser('anna');
        $ben  = $this->createUser('ben');
        $room = $this->createRoom($anna, $this->createServer($anna), [$ben]);
        $path = '/conferences/' . $room->getUidReal();
        $this->asUser($anna)->call('DELETE', $path);

        $this->assertStatus(204);
        $this->assertEmailCount(2);
        self::assertNull($this->reload($room)->getModerator());
        $this->call('DELETE', $path);
        $this->assertProblem(404, 'not_found');
    }

    public function testListPagesThroughThePeriodWithoutGapsOrRepetitions(): void
    {
        $anna   = $this->createUser('anna');
        $ben    = $this->createUser('ben');
        $server = $this->createServer($anna);
        $ids    = [];
        // Three conferences with the same start: the order must be stable
        foreach (['+1 day', '+2 days', '+2 days', '+2 days', '+3 days'] as $start) {
            $ids[] = $this->createRoom($anna, $server, [$ben], new \DateTimeImmutable($start)->format('Y-m-d\T10:00:00P'))->getUidReal();
        }
        $running = $this->createRoom($anna, $server, [$ben], '-30 minutes')->getUidReal();
        $this->createRoom($anna, $server, [$ben], '-2 hours');
        $this->createRoom($anna, $server, [$ben], '+91 days');
        $this->createRoom($anna, $server, [], '+1 day');
        $permanent = $this->createRoom($anna, $server, [$ben], type: 'persistent')->getUidReal();

        $found  = [];
        $cursor = null;
        $pages  = 0;
        do {
            $this->asUser($ben)->call('GET', '/conferences?limit=2' . ($cursor ? '&cursor=' . rawurlencode($cursor) : ''));
            $this->assertStatus(200);
            array_push($found, ...array_column($this->json()['items'], 'id'));
            $cursor = $this->json()['nextCursor'];
            $pages++;
        } while ($cursor !== null && $pages < 10);

        self::assertSame(3, $pages);
        self::assertSame($running, $found[0]);
        self::assertSame($ids[0], $found[1]);
        self::assertSame($ids[4], $found[5]);
        self::assertEqualsCanonicalizing([$running, ...$ids], $found);

        $this->call('GET', '/conferences?collection=persistent');
        self::assertSame([$permanent], array_column($this->json()['items'], 'id'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidQueries(): iterable
    {
        yield 'limit 0' => ['limit=0', 'validation_failed'];
        yield 'limit 101' => ['limit=101', 'validation_failed'];
        yield 'period too long' => ['from=2030-01-01T00:00:00Z&to=2031-06-01T00:00:00Z', 'validation_failed'];
        yield 'period reversed' => ['from=2030-01-02T00:00:00Z&to=2030-01-01T00:00:00Z', 'validation_failed'];
        yield 'no date' => ['from=today', 'validation_failed'];
        yield 'unknown collection' => ['collection=all', 'validation_failed'];
        yield 'unknown parameter' => ['user=1', 'validation_failed'];
        yield 'broken cursor' => ['cursor=abc', 'invalid_cursor'];
        yield 'cursor of an array' => ['cursor=W10', 'invalid_cursor'];
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidQueries(string $query, string $code): void
    {
        $this->asUser($this->createUser('anna'))->call('GET', '/conferences?' . $query);

        $this->assertProblem(422, $code);
    }

    public function testConferenceIsNotFoundByInternalIds(): void
    {
        $anna = $this->createUser('anna');
        $room = $this->createRoom($anna, $this->createServer($anna));
        foreach ([$room->getId(), $room->getUid(), '%27%20OR%201=1'] as $id) {
            $this->asUser($anna)->call('GET', '/conferences/' . $id);
            $this->assertStatus(404);
        }
    }

    public function testWebInterfaceOffersTheSameDurations(): void
    {
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'test@local.de']);
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/room/new');

        $offered = $crawler->filter('#room_duration option')->each(static fn($option): int => (int)$option->attr('value'));
        self::assertSame(CreateConferenceInput::DURATIONS, $offered);
    }
}
