<?php

namespace App\Api\V2\Mapper;

use App\Api\V2\Dto\ConferenceType;
use App\Api\V2\Dto\ConferenceView;
use App\Api\V2\Dto\ParticipantView;
use App\Api\V2\Dto\PermissionsView;
use App\Api\V2\Dto\PersonView;
use App\Api\V2\Dto\ProfileView;
use App\Api\V2\Dto\ServerReference;
use App\Api\V2\Dto\ServerView;
use App\Api\V2\Security\ConferenceVoter;
use App\Entity\Rooms;
use App\Entity\RoomsUser;
use App\Entity\Server;
use App\Entity\User;
use App\Service\Theme\ThemeService;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The only way from entities to responses. Never put User::uid, the Keycloak id or a secret of the server in here.
 */
class ApiMapper
{
    public function __construct(
        private readonly ThemeService                  $themeService,
        private readonly UrlGeneratorInterface         $urlGenerator,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    public function profile(User $user): ProfileView
    {
        return new ProfileView(
            $user->getApiId(),
            $this->name($user),
            $user->getFirstName(),
            $user->getLastName(),
            $user->getEmail(),
            $user->getTimeZone(),
        );
    }

    public function person(User $user): PersonView
    {
        return new PersonView($user->getApiId(), $this->name($user));
    }

    public function server(Server $server): ServerView
    {
        $features = array_keys(array_filter([
            'chat'       => !$server->isDisableChat(),
            'whiteboard' => !$server->isDisableWhiteboard(),
            'etherpad'   => !$server->isDisableEtherpad(),
        ]));

        return new ServerView((int)$server->getId(), (string)$server->getServerName(), $features);
    }

    public function conference(Rooms $room): ConferenceView
    {
        $type     = ConferenceType::fromRoom($room);
        $timeZone = $room->getTimeZone() ?: date_default_timezone_get();
        $hasDate  = $type === ConferenceType::Meeting || $type === ConferenceType::Series;

        return new ConferenceView(
            id: (string)$room->getUidReal(),
            name: (string)$room->getName(),
            type: $type,
            start: $hasDate ? $this->time($room->getStartUtc(), $timeZone) : null,
            end: $hasDate ? $this->time($room->getEndDateUtc(), $timeZone) : null,
            durationMinutes: (int)$room->getDuration(),
            timeZone: $timeZone,
            agenda: $room->getAgenda(),
            lobby: (bool)$room->getLobby(),
            server: new ServerReference((int)$room->getServer()->getId(), (string)$room->getServer()->getServerName()),
            organizer: $this->person($room->getModerator()),
            permissions: new PermissionsView(
                edit: $type === ConferenceType::Meeting && $this->authorizationChecker->isGranted(ConferenceVoter::EDIT, $room),
                delete: $type === ConferenceType::Meeting && $this->authorizationChecker->isGranted(ConferenceVoter::DELETE, $room),
                viewParticipants: $this->authorizationChecker->isGranted(ConferenceVoter::VIEW_PARTICIPANTS, $room),
                manageParticipants: $type === ConferenceType::Meeting && $this->authorizationChecker->isGranted(ConferenceVoter::MANAGE_PARTICIPANTS, $room),
            ),
            joinUrl: $this->urlGenerator->generate('room_join', ['type' => 'b', 'room' => $room->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
        );
    }

    public function participant(Rooms $room, User $participant, ?RoomsUser $permission, User $viewer): ParticipantView
    {
        $isOrganizer   = $participant === $room->getModerator();
        $mayReadEmail  = $participant === $viewer || $this->authorizationChecker->isGranted(ConferenceVoter::MANAGE_PARTICIPANTS, $room);
        $name          = $this->name($participant);
        // Without a name the username stands in, which is the e-mail address for invited people
        $nameIsAddress = $name === $participant->getEmail() || str_contains($name, '@');

        return new ParticipantView(
            id: $participant->getApiId(),
            name: $nameIsAddress && !$mayReadEmail ? null : $name,
            email: $mayReadEmail ? $participant->getEmail() : null,
            organizer: $isOrganizer,
            moderator: $isOrganizer || $permission?->getModerator(),
            lobbyModerator: $isOrganizer || $permission?->getLobbyModerator(),
        );
    }

    /**
     * Changes with every change of the conference and is the same for every viewer.
     */
    public function etag(Rooms $room): string
    {
        return '"' . hash('sha256', (string)json_encode([
            $room->getUidReal(),
            $room->getSequence(),
            $room->getName(),
            $room->getStartUtc()?->getTimestamp(),
            $room->getDuration(),
            $room->getTimeZone(),
            $room->getAgenda(),
            (bool)$room->getLobby(),
            $room->getServer()?->getId(),
            $room->getModerator()?->getId(),
        ])) . '"';
    }

    private function time(?\DateTimeImmutable $time, string $timeZone): ?string
    {
        return $time?->setTimezone(new \DateTimeZone($timeZone))->format(\DateTimeInterface::RFC3339);
    }

    private function name(User $user): string
    {
        return $user->getFormatedName((string)$this->themeService->getApplicationProperties('laf_showNameFrontend'));
    }
}
