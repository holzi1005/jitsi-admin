<?php

namespace App\UseCase\Conference;

use App\Entity\Rooms;
use App\Entity\User;
use App\Service\RemoveRoomService;
use App\Service\RepeaterService;
use Symfony\Contracts\Translation\TranslatorInterface;

class DeleteConference
{
    public function __construct(
        private readonly RemoveRoomService   $removeRoomService,
        private readonly RepeaterService     $repeaterService,
        private readonly TranslatorInterface $translator,
        private readonly ConferenceRules     $rules,
    ) {
    }

    public function execute(User $actor, Rooms $room): void
    {
        $this->rules->assertMayOrganize($actor, $room);

        if ($room->getRepeater()) {
            $repeater = $room->getRepeater();
            $this->repeaterService->sendEMail(
                $repeater,
                'email/repeaterEdit.html.twig',
                $this->translator->trans('Die Serienvideokonferenz {name} wurde bearbeitet', ['{name}' => $repeater->getPrototyp()->getName()]),
                ['room' => $repeater->getPrototyp()]
            );
            $room->setRepeater(null);
        }

        if (!$this->removeRoomService->deleteRoom($room)) {
            throw new ConferenceException(ConferenceError::DeletionFailed);
        }
    }
}
