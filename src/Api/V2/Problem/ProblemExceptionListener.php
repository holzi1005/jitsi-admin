<?php

namespace App\Api\V2\Problem;

use App\Api\V2\ApiPath;
use App\UseCase\Conference\ConferenceError;
use App\UseCase\Conference\ConferenceException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Turns every exception below /api/v2 into a problem response. Internal messages never leave the application.
 */
class ProblemExceptionListener
{
    public function __construct(private readonly ProblemResponseFactory $problems)
    {
    }

    /**
     * Errors of the caller. Runs before the ErrorListener of Symfony, so that they do not fill the error log.
     * Access denied exceptions stay with the firewall.
     */
    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: 10)]
    public function onClientError(ExceptionEvent $event): void
    {
        if (!ApiPath::matches($event->getRequest())) {
            return;
        }

        $response = $this->createClientError($event->getThrowable());
        if ($response) {
            $event->setResponse($response);
        }
    }

    /**
     * Everything else has been logged by Symfony when this listener runs.
     */
    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: -100)]
    public function onServerError(ExceptionEvent $event): void
    {
        if (!ApiPath::matches($event->getRequest())) {
            return;
        }

        $event->setResponse($this->problems->create(
            Response::HTTP_INTERNAL_SERVER_ERROR,
            ProblemCode::INTERNAL_ERROR,
            'The request could not be processed.'
        ));
    }

    private function createClientError(\Throwable $exception): ?JsonResponse
    {
        if ($exception instanceof ApiProblemException) {
            return $this->problems->fromException($exception);
        }
        if ($exception instanceof ConferenceException) {
            return $exception->error === ConferenceError::DeletionFailed ? null : $this->fromUseCase($exception);
        }
        if ($exception instanceof ExtraAttributesException) {
            return $this->validationProblem(array_map(
                static fn(string $field): array => ['field' => $field, 'message' => 'This field is not known.'],
                array_values($exception->getExtraAttributes())
            ));
        }
        if (!$exception instanceof HttpExceptionInterface || $exception->getStatusCode() >= 500) {
            return null;
        }

        $previous = $exception->getPrevious();
        if ($previous instanceof ExtraAttributesException) {
            return $this->createClientError($previous);
        }
        if ($previous instanceof ValidationFailedException) {
            $errors = [];
            foreach ($previous->getViolations() as $violation) {
                $errors[] = ['field' => $violation->getPropertyPath(), 'message' => (string)$violation->getMessage()];
            }
            return $this->validationProblem($errors);
        }

        $status = $exception->getStatusCode();
        /** @var array<string, string> $headers */
        $headers = $exception->getHeaders();

        return match ($status) {
            Response::HTTP_NOT_FOUND            => $this->problems->create($status, ProblemCode::NOT_FOUND, 'There is nothing at this address.'),
            Response::HTTP_FORBIDDEN            => $this->problems->create($status, ProblemCode::FORBIDDEN, 'You are not allowed to do this.'),
            Response::HTTP_UNPROCESSABLE_ENTITY => $this->problems->create($status, ProblemCode::VALIDATION_FAILED, 'The request contains no valid data.'),
            default                             => $this->problems->create($status, ProblemCode::BAD_REQUEST, Response::$statusTexts[$status] ?? 'Bad request', [], $headers),
        };
    }

    /**
     * @param array<int, array{field: string, message: string}> $errors
     */
    private function validationProblem(array $errors): JsonResponse
    {
        return $this->problems->create(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            ProblemCode::VALIDATION_FAILED,
            'At least one field is not valid.',
            $errors
        );
    }

    private function fromUseCase(ConferenceException $exception): JsonResponse
    {
        [$status, $detail, $field] = match ($exception->error) {
            ConferenceError::NotAllowed         => [403, 'You are not allowed to do this.', null],
            ConferenceError::NotADeputy         => [403, 'You are not a deputy of this person.', null],
            ConferenceError::ServerNotAvailable => [422, 'This server is not available to you.', 'serverId'],
            ConferenceError::Invalid            => [422, 'The conference is not valid.', null],
            ConferenceError::InPast             => [422, 'The conference would be over already.', 'start'],
            ConferenceError::TimeZoneNotAllowed => [422, 'This installation does not allow to choose a time zone.', 'timeZone'],
            ConferenceError::LobbyNotAvailable  => [422, 'This installation does not allow to change the lobby.', 'lobby'],
            ConferenceError::Running            => [409, 'The server cannot be changed while somebody is in the conference.', null],
            ConferenceError::Started            => [409, 'Name and agenda cannot be changed after the start.', null],
            ConferenceError::NotAParticipant    => [404, 'This person is not a participant.', null],
            ConferenceError::OrganizerImmutable => [409, 'The organizer always takes part as moderator.', null],
            ConferenceError::RoleLocked         => [409, 'This person must not become a moderator.', null],
            ConferenceError::DeletionFailed     => [500, 'The request could not be processed.', null],
        };

        $errors = $field !== null ? [['field' => $field, 'message' => $detail]] : [];
        foreach ($exception->messages as $message) {
            if ($exception->error === ConferenceError::Invalid) {
                $errors[] = ['field' => '', 'message' => $message];
            }
        }

        return $this->problems->create($status, $exception->error->value, $detail, $errors);
    }
}
