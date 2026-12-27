<?php

namespace App\Api\V2\Dto;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

class Rfc3339Validator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof Rfc3339) {
            throw new UnexpectedTypeException($constraint, Rfc3339::class);
        }
        if ($value === null) {
            return;
        }
        $date = is_string($value) ? Rfc3339::parse($value) : null;
        if ($date === null) {
            $this->context->buildViolation($constraint->message)->addViolation();
        } elseif ($constraint->stored && (int)$date->format('Y') > Rfc3339::LAST_YEAR) {
            $this->context->buildViolation($constraint->tooLateMessage)->addViolation();
        }
    }
}
