<?php

namespace App\Api\V2\Dto;

/**
 * What the calling user may do with the conference, as long as the scopes of the token allow it too.
 */
final readonly class PermissionsView
{
    public function __construct(
        public bool $edit,
        public bool $delete,
        public bool $viewParticipants,
        public bool $manageParticipants,
    ) {
    }
}
