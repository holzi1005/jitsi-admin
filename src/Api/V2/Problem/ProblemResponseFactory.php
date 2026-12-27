<?php

namespace App\Api\V2\Problem;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Builds error responses as described in RFC 9457.
 */
class ProblemResponseFactory
{
    /**
     * @param array<int, array{field: string, message: string}> $errors
     * @param array<string, string> $headers
     */
    public function create(int $status, string $code, string $detail, array $errors = [], array $headers = []): JsonResponse
    {
        $data = [
            'type'   => 'about:blank',
            'title'  => Response::$statusTexts[$status] ?? 'Error',
            'status' => $status,
            'code'   => $code,
            'detail' => $detail,
        ];
        if ($errors !== []) {
            $data['errors'] = $errors;
        }

        return new JsonResponse($data, $status, ['Content-Type' => 'application/problem+json'] + $headers);
    }

    public function fromException(ApiProblemException $exception): JsonResponse
    {
        return $this->create($exception->status, $exception->problemCode, $exception->detail, $exception->errors, $exception->headers);
    }
}
