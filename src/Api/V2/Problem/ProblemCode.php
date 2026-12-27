<?php

namespace App\Api\V2\Problem;

/**
 * Stable error codes of the API v2, next to those of App\UseCase\Conference\ConferenceError.
 * Clients rely on them: add codes, never rename or reuse one.
 */
final class ProblemCode
{
    public const string INVALID_TOKEN           = 'invalid_token';
    public const string TOKEN_MISSING           = 'token_missing';
    public const string USER_NOT_LINKED         = 'user_not_linked';
    public const string SERVICE_ACCOUNT         = 'service_account_not_allowed';
    public const string TERMS_NOT_ACCEPTED      = 'terms_not_accepted';
    public const string INSUFFICIENT_SCOPE      = 'insufficient_scope';
    public const string FORBIDDEN               = 'forbidden';
    public const string NOT_FOUND               = 'not_found';
    public const string BAD_REQUEST             = 'bad_request';
    public const string VALIDATION_FAILED       = 'validation_failed';
    public const string INVALID_CURSOR          = 'invalid_cursor';
    public const string READ_ONLY_TYPE          = 'conference_type_read_only';
    public const string PRECONDITION_FAILED     = 'precondition_failed';
    public const string IDEMPOTENCY_IN_PROGRESS = 'idempotency_in_progress';
    public const string IDEMPOTENCY_MISMATCH    = 'idempotency_key_reused';
    public const string IDEMPOTENCY_GONE        = 'idempotency_result_gone';
    public const string PAYLOAD_TOO_LARGE       = 'payload_too_large';
    public const string RATE_LIMITED            = 'rate_limited';
    public const string INTERNAL_ERROR          = 'internal_error';
}
