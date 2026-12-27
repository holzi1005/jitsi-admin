<?php

namespace App\Tests\API\V2;

use App\Entity\Deputy;
use App\Entity\LdapUserProperties;
use App\Entity\User;

class ParticipantTest extends ApiV2TestCase
{
    public function testInvitationGoesToNewPeopleOnly(): void
    {
        $anna = $this->createUser('anna');
        $ben  = $this->createUser('ben');
        $carl = $this->createUser('carl');
        $room = $this->createRoom($anna, $this->createServer($anna), [$ben]);
        $this->asUser($anna)->call(
            'POST',
            '/conferences/' . $room->getUidReal() . '/participants',
            [
            'emails' => ['ben@example.org', 'carl@example.org', 'Carl@example.org', 'unknown@example.org'],
            ]
        );

        $this->assertStatus(200);
        $results = array_column($this->json()['items'], null, 'email');
        self::assertSame('already_participant', $results['ben@example.org']['status']);
        self::assertSame('invited', $results['carl@example.org']['status']);
        self::assertSame($carl->getApiId(), $results['carl@example.org']['participantId']);
        self::assertSame('invited', $results['unknown@example.org']['status']);
        self::assertCount(3, $results);
        $this->assertEmailCount(2);

        $this->call('POST', '/conferences/' . $room->getUidReal() . '/participants', ['emails' => ['carl@example.org']]);
        self::assertSame('already_participant', $this->json()['items'][0]['status']);
        $this->assertEmailCount(0);
        self::assertCount(4, $this->reload($room)->getUser());
    }

    public function testUnknownPeopleAreNotCreatedIfTheInstallationForbidsIt(): void
    {
        $this->setEnvironment(['strict_allow_user_creation' => '0']);
        $anna = $this->createUser('anna');
        $room = $this->createRoom($anna, $this->createServer($anna));
        $this->asUser($anna)->call('POST', '/conferences/' . $room->getUidReal() . '/participants', ['emails' => ['unknown@example.org']]);

        $this->assertStatus(200);
        self::assertSame([['email' => 'unknown@example.org', 'status' => 'rejected', 'participantId' => null]], $this->json()['items']);
        $this->assertEmailCount(0);
        self::assertNull($this->em()->getRepository(User::class)->findOneBy(['email' => 'unknown@example.org']));
    }

    public function testInvalidListsAreRefused(): void
    {
        $anna = $this->createUser('anna');
        $room = $this->createRoom($anna, $this->createServer($anna));
        $path = '/conferences/' . $room->getUidReal() . '/participants';
        $many = array_map(static fn(int $i): string => "p$i@example.org", range(1, 51));
        foreach ([[], $many, ['anna'], [['a' => 1]], [7], ['a@example.org' . "\n" . 'b@example.org']] as $emails) {
            $this->asUser($anna)->call('POST', $path, ['emails' => $emails]);
            $this->assertProblem(422, 'validation_failed');
        }
    }

    public function testRolesAreTargetValues(): void
    {
        $anna = $this->createUser('anna');
        $ben  = $this->createUser('ben');
        $room = $this->createRoom($anna, $this->createServer($anna), [$ben]);
        $path = '/conferences/' . $room->getUidReal() . '/participants/' . $ben->getApiId();

        foreach ([1, 2] as $_) {
            $this->asUser($anna)->call('PATCH', $path, ['moderator' => true]);
            $this->assertStatus(200);
            self::assertTrue($this->json()['moderator']);
            self::assertFalse($this->json()['lobbyModerator']);
        }
        $this->call('PATCH', $path, ['moderator' => false, 'lobbyModerator' => true]);
        self::assertFalse($this->json()['moderator']);
        self::assertTrue($this->json()['lobbyModerator']);
    }

    public function testLockedPeopleAreNotPromoted(): void
    {
        $anna = $this->createUser('anna');
        $ben  = $this->createUser('ben');
        $ldap = new LdapUserProperties();
        $ldap->setLdapDn('ben')->setRdn('uid=ben')->setLdapHost('ldap.example.org')->setLdapNumber('ldap_3');
        $ben->setLdapUserProperties($ldap);
        $this->em()->flush();
        $room = $this->createRoom($anna, $this->createServer($anna), [$ben]);
        $this->asUser($anna)->call('PATCH', '/conferences/' . $room->getUidReal() . '/participants/' . $ben->getApiId(), ['moderator' => true]);

        $this->assertProblem(409, 'role_locked');
    }

    public function testOrganizerStays(): void
    {
        $anna = $this->createUser('anna');
        $room = $this->createRoom($anna, $this->createServer($anna));
        $path = '/conferences/' . $room->getUidReal() . '/participants/' . $anna->getApiId();
        $this->asUser($anna)->call('DELETE', $path);
        $this->assertProblem(409, 'organizer_immutable');
        $this->call('PATCH', $path, ['moderator' => false]);
        $this->assertProblem(409, 'organizer_immutable');
    }

    public function testParticipantsMayLeaveButNotRemoveOthers(): void
    {
        $anna = $this->createUser('anna');
        $ben  = $this->createUser('ben');
        $carl = $this->createUser('carl');
        $room = $this->createRoom($anna, $this->createServer($anna), [$ben, $carl]);
        $path = '/conferences/' . $room->getUidReal() . '/participants/';

        $this->asUser($ben)->call('DELETE', $path . $carl->getApiId());
        $this->assertProblem(403, 'forbidden');
        $this->call('DELETE', $path . $ben->getApiId());
        $this->assertStatus(204);
        $this->call('GET', '/conferences/' . $room->getUidReal());
        $this->assertStatus(404);

        $this->asUser($anna)->call('DELETE', $path . $ben->getApiId());
        $this->assertProblem(404, 'participant_not_found');
    }

    public function testAddressesAreOnlyVisibleForThoseWhoNeedThem(): void
    {
        $anna  = $this->createUser('anna', 'Anna');
        $ben   = $this->createUser('ben', 'Ben');
        $guest = $this->createUser('guest');
        $room  = $this->createRoom($anna, $this->createServer($anna), [$ben, $guest]);
        $path  = '/conferences/' . $room->getUidReal() . '/participants';

        $this->asUser($anna)->call('GET', $path);
        self::assertCount(3, array_filter(array_column($this->json()['items'], 'email')));

        $this->asUser($ben)->call('GET', $path);
        $people = array_column($this->json()['items'], null, 'id');
        self::assertSame('ben@example.org', $people[$ben->getApiId()]['email']);
        self::assertNull($people[$anna->getApiId()]['email']);
        self::assertNull($people[$guest->getApiId()]['name']);
        self::assertStringNotContainsString('guest@example.org', (string)$this->client->getResponse()->getContent());
        self::assertStringNotContainsString('anna@example.org', (string)$this->client->getResponse()->getContent());
    }

    public function testDeputyActsForTheManagerUntilTheDelegationEnds(): void
    {
        $manager  = $this->createUser('manager', 'Mona');
        $deputy   = $this->createUser('deputy', 'Dora');
        $server   = $this->createServer($deputy);
        $relation = $this->makeDeputy($deputy, $manager);
        $input    = [
            'name'            => 'For the manager',
            'start'           => '2030-01-31T14:00:00+01:00',
            'durationMinutes' => 60,
            'serverId'        => $server->getId(),
            'onBehalfOf'      => $manager->getApiId(),
        ];

        $this->asUser($deputy)->call('GET', '/me/delegations');
        self::assertSame([$manager->getApiId()], array_column($this->json()['items'], 'id'));

        $this->call('POST', '/conferences', $input);
        $this->assertStatus(201);
        self::assertSame($manager->getApiId(), $this->json()['organizer']['id']);
        $path = '/conferences/' . $this->json()['id'];
        $this->call('PATCH', $path, ['name' => 'Changed']);
        $this->assertStatus(200);

        // The other direction gives no rights
        $this->asUser($manager)->call('POST', '/conferences', ['onBehalfOf' => $deputy->getApiId()] + $input);
        $this->assertProblem(403, 'delegation_missing');

        $this->em()->remove($this->em()->find(Deputy::class, $relation->getId()));
        $this->em()->flush();
        $this->asUser($deputy)->call('POST', '/conferences', $input);
        $this->assertProblem(403, 'delegation_missing');
        $this->call('PATCH', $path, ['name' => 'Too late']);
        $this->assertProblem(404, 'not_found');
    }
}
