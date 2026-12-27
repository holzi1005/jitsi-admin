<?php

namespace App\Controller;

use App\Entity\Rooms;
use App\Entity\Server;
use App\Form\Type\RoomType;
use App\Helper\JitsiAdminController;
use App\Helper\UidGeneratorHelper;
use App\Service\NewRoomService;
use App\Service\RoomCheckService;
use App\Service\RoomGeneratorService;
use App\Service\SchedulingService;
use App\Service\ServerUserManagment;
use App\Service\UserService;
use App\Service\Webhook\RoomStatusFrontendService;
use App\UseCase\Conference\ConferenceException;
use App\UseCase\Conference\CreateConference;
use App\UseCase\Conference\DeleteConference;
use App\UseCase\Conference\UpdateConference;
use App\UtilsHelper;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

class RoomController extends JitsiAdminController
{


    #[\Symfony\Component\Routing\Attribute\Route(path: '/room/new', name: 'room_new')]
    public function newRoom(
        Request                   $request,
        TranslatorInterface       $translator,
        ServerUserManagment       $serverUserManagment,
        NewRoomService            $newRoomService,
        CreateConference          $createConference,
        UpdateConference          $updateConference,
        RoomStatusFrontendService $roomStatusFrontendService,
    ): Response {
        $room = $newRoomService->newRoomService(request: $request, myUser: $this->getUser());
        if ($room instanceof Response) {
            return $room;
        }
        $servers = $serverUserManagment->getServersFromUser($this->getUser());
        $id      = $request->get('id') ?? null;
        $edit    = ($id !== null);
        $title   = $edit ? $translator->trans('Konferenz bearbeiten') : $translator->trans('Neue Konferenz erstellen');
        $roomold = clone $room;

        $hasParticipants = false;
        if ($edit) {
            $hasParticipants = count($roomStatusFrontendService->numberOfOccupants($room)) > 0;
        }

        $form = $this->createForm(
            RoomType::class,
            $room,
            [
                'user'           => $this->getUser(),
                'server'         => $servers,
                'serverDisabled' => $hasParticipants,
                'e2eeDisabled'   => $hasParticipants,
                'action'         => $this->generateUrl(
                    'room_new',
                    [
                        'id' => $room->getId()
                    ]
                ),
                'isEdit'         => (bool)$edit
            ]
        );
        $form->remove('scheduleMeeting');

        if ($edit) {
            $form->remove('moderator');
            /** @var string|int|bool|null $allowServerChangeWhenDisabled */
            $allowServerChangeWhenDisabled = $this->parameterBag->get('ALLOW_SERVER_CHANGE_WHEN_DISABLED');
            if ($allowServerChangeWhenDisabled == 0) {
                if (!in_array($room->getServer(), $servers)) {
                    $form->remove('server');
                }
            }
        }

        try {
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $room = $form->getData();

                if ($edit) {
                    $updateConference->save($this->getUser(), $roomold, $room);
                    $this->addFlash('success', $translator->trans('Konferenz erfolgreich bearbeitet'));
                } else {
                    $createConference->save($room);
                    $this->addFlash('success', $translator->trans('Konferenz erfolgreich erstellt'));
                }

                $modalUrl = base64_encode($this->generateUrl('room_add_user', ['room' => $room->getId()]));
                if ($room->getScheduleMeeting()) {
                    $modalUrl = base64_encode($this->generateUrl('schedule_admin', ['id' => $room->getId()]));
                }

                $this->addFlash('modalUrl', $modalUrl);
                $res = $this->generateUrl('dashboard');

                return new JsonResponse(['error' => false, 'redirectUrl' => $res, 'cookie' => ['room_server' => $room->getServer()->getId()]]);
            }

            if ($form->isSubmitted() && !$form->isValid()) {
                return new JsonResponse(['error' => true, 'messages' => [$translator->trans('Fehler, Bitte Laden Sie die Seite neu')]]);
            }
        } catch (ConferenceException $e) {
            return new JsonResponse(['error' => true, 'messages' => $e->messages]);
        } catch (\Exception $e) {
            $this->logger->error($e->getMessage());
            $this->addFlash('danger', 'Fehler, Bitte kontrollieren Sie ihre Daten.');
            $res = $this->generateUrl('dashboard');
            return new JsonResponse(['error' => false, 'redirectUrl' => $res]);
        }

        return $this->render(
            'base/__newRoomModal.html.twig',
            ['isEdit' => $edit, 'server' => $servers, 'serverchoose' => $room->getServer(), 'form' => $form->createView(), 'title' => $title]
        );
    }


    #[\Symfony\Component\Routing\Attribute\Route(path: '/room/remove', name: 'room_remove')]
    public function roomRemove(
        Request          $request,
        DeleteConference $deleteConference
    ): Response {
        $room  = $this->doctrine->getRepository(Rooms::class)->findOneBy(['id' => $request->get('room')]);
        $color = 'danger';
        $snack = 'Keine Berechtigung';

        if (UtilsHelper::isAllowedToOrganizeRoom($this->getUser(), $room)) {
            try {
                $deleteConference->execute($this->getUser(), $room);
                $snack = $this->translator->trans('Konferenz gelöscht');
                $color = 'success';
            } catch (ConferenceException) {
                $snack = $this->translator->trans('Fehler, Bitte Laden Sie die Seite neu');
            }
        }
        $this->addFlash($color, $snack);

        return $this->redirectToRoute('dashboard');
    }

    /**
     * Clones a room. The route parameter identifies the room to clone FROM; the
     * form edits the new (in-memory) room.
     * The form's data object is $roomNew: that is where the edited values live.
     */
    #[\Symfony\Component\Routing\Attribute\Route(path: '/room/clone/{roomId}', name: 'room_clone')]
    public function roomClone(
        string               $roomId,
        RoomGeneratorService $roomGeneratorService,
        RoomCheckService     $roomCheckService,
        Request              $request,
        UserService          $userService,
        TranslatorInterface  $translator,
        SchedulingService    $schedulingService,
        ServerUserManagment  $serverUserManagment
    ): Response {
        $roomOld = $this->doctrine->getRepository(Rooms::class)->find($roomId);
        $edit    = true;
        $roomNew = $roomOld->duplicate();
        $roomNew->setStart(null);
        $roomNew->setEnddate(null);
        $roomNew = $roomGeneratorService->createCallerId($roomNew);

        $roomNew->setUid(UidGeneratorHelper::generate());
        $roomNew->setSequence(0);

        $snack = $translator->trans('Keine Berechtigung');
        $title = $translator->trans('Konferenz duplizieren');

        if (UtilsHelper::isAllowedToOrganizeRoom($this->getUser(), $roomNew)) {
            $servers = $serverUserManagment->getServersFromUser($this->getUser());
            if ($request->get('serverfake')) {
                $tmp = $this->doctrine->getRepository(Server::class)->find($request->get('serverfake'));
                if ($tmp) {
                    $serverChhose = $tmp;
                    $roomNew->setServer($serverChhose);
                }
            }

            // The route clones FROM this room; the form edits the in-memory clone and persists it on submit
            $params = ['server' => $servers, 'action' => $this->generateUrl('room_clone', ['roomId' => $roomOld->getId()])];
            $form = $this->createForm(RoomType::class, $roomNew, $params);
            $form->remove('scheduleMeeting');
            $form->handleRequest($request);

            $serverChhose = $roomNew->getServer();

            if ($form->isSubmitted() && $form->isValid()) {
                $roomNew = $form->getData();
                $roomNew->setUidReal(UidGeneratorHelper::generate());
                $roomNew->setUidModerator(UidGeneratorHelper::generate());
                $roomNew->setUidParticipant(UidGeneratorHelper::generate());
                $roomNew->setSequence(0);
                $roomNew->setUid(UidGeneratorHelper::generate());
                $em      = $this->doctrine->getManager();
                $error   = [];
                $roomNew = $roomCheckService->checkRoom($roomNew, $error);
                if (sizeof($error) > 0) {
                    return new JsonResponse(['error' => true, 'messages' => $error]);
                }

                $em->persist($roomNew);
                $em->flush();

                $schedulingService->createScheduling($roomNew);
                foreach ($roomOld->getUser() as $user) {
                    $userService->addUser($user, $roomNew);
                }
                $snack = $translator->trans('Konferenz erfolgreich erstellt');
                $this->addFlash('success', $snack);
                $this->addFlash('modalUrl', base64_encode($this->generateUrl('room_add_user', ['room' => $roomNew->getId()])));
                $res = $this->generateUrl('dashboard');
                return new JsonResponse(['error' => false, 'redirectUrl' => $res, 'cookie' => ['room_server' => $roomNew->getServer()->getId()]]);
            }
            return $this->render(
                'base/__newRoomModal.html.twig',
                ['isEdit' => $edit, 'form' => $form->createView(), 'server' => $servers, 'serverchoose' => $serverChhose, 'title' => $title]
            );
        }

        $snack = $translator->trans('Fehler, Bitte kontrollieren Sie ihre Daten.');
        $this->addFlash('danger', $snack);
        $res = $this->generateUrl('dashboard');

        return new JsonResponse(['error' => false, 'redirectUrl' => $res]);
    }

}
