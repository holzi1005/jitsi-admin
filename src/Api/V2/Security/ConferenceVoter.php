<?php

namespace App\Api\V2\Security;

use App\Entity\Rooms;
use App\Entity\User;
use App\Service\Theme\ThemeService;
use App\UtilsHelper;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, Rooms>
 */
class ConferenceVoter extends Voter
{
    public const string VIEW                = 'API_CONFERENCE_VIEW';
    public const string VIEW_PARTICIPANTS   = 'API_CONFERENCE_VIEW_PARTICIPANTS';
    public const string EDIT                = 'API_CONFERENCE_EDIT';
    public const string DELETE              = 'API_CONFERENCE_DELETE';
    public const string MANAGE_PARTICIPANTS = 'API_CONFERENCE_MANAGE_PARTICIPANTS';

    private const array ATTRIBUTES = [self::VIEW, self::VIEW_PARTICIPANTS, self::EDIT, self::DELETE, self::MANAGE_PARTICIPANTS];

    public function __construct(private readonly ThemeService $themeService)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Rooms && in_array($attribute, self::ATTRIBUTES, true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        // A deleted conference stays in the database without a moderator
        if (!$user instanceof User || $subject->getModerator() === null) {
            return false;
        }
        if (UtilsHelper::isAllowedToOrganizeRoom($user, $subject)) {
            return true;
        }

        return match ($attribute) {
            self::VIEW              => $this->isVisible($user, $subject),
            self::VIEW_PARTICIPANTS => $this->isVisible($user, $subject)
                && $this->themeService->getApplicationProperties('LAF_SHOW_PARTICIPANTS_ON_PARTICIPANTS') != 0,
            default                 => false,
        };
    }

    /**
     * Same rule as RoomsRepository::findRoomsForDashboard()
     */
    private function isVisible(User $user, Rooms $room): bool
    {
        if ($room->getUser()->contains($user)) {
            return true;
        }

        return !$room->getPersistantRoom() && !$room->getScheduleMeeting() && $room->getModerator()?->getDeputy()->contains($user);
    }
}
