<?php

namespace App\Api\V2\Security;

use App\Api\V2\Problem\ProblemCode;
use App\Api\V2\Problem\ProblemResponseFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;

class ApiAccessDeniedHandler implements AccessDeniedHandlerInterface
{
    public function __construct(private readonly ProblemResponseFactory $problems)
    {
    }

    public function handle(Request $request, AccessDeniedException $accessDeniedException): Response
    {
        return $this->problems->create(Response::HTTP_FORBIDDEN, ProblemCode::FORBIDDEN, 'You are not allowed to do this.');
    }
}
