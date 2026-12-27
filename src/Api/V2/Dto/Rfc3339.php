<?php

namespace App\Api\V2\Dto;

use Symfony\Component\Validator\Constraint;

/**
 * A point in time with an explicit offset, e.g. 2027-01-31T14:00:00+01:00. Fractions of a second are ignored.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
class Rfc3339 extends Constraint
{
    public string $message = 'Use a date and time with offset, e.g. 2027-01-31T14:00:00+01:00.';

    /** The database stores the start as 32 bit timestamp */
    public const int LAST_YEAR = 2037;

    public string $tooLateMessage = 'Use a year up to 2037.';

    /**
     * @param list<string>|null $groups
     */
    public function __construct(public bool $stored = false, ?array $groups = null, mixed $payload = null)
    {
        parent::__construct(null, $groups, $payload);
    }

    public static function parse(string $value): ?\DateTimeImmutable
    {
        if (!preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})(?:\.\d+)?(Z|[+-]\d{2}:\d{2})$/', $value, $parts)) {
            return null;
        }

        $date   = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $parts[1] . 'T' . $parts[2] . $parts[3]);
        $errors = \DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && $errors['warning_count'] > 0)) {
            return null;
        }

        return $date;
    }
}
