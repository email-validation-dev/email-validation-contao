<?php

declare(strict_types=1);

namespace EmailValidationOrg\ContaoBundle;

/**
 * What one check decided. `refused`: the form must not accept the address.
 * `status`, `reason` and `action`: the API's answer (null when no check was made or it
 * failed). `error`: why the check could not be made (`missing_key`,
 * `visitor_limit`, an API error code, `timeout`, ...), else null. Never shown
 * to the visitor: the visitor sees one message, whatever the status.
 */
final class Outcome
{
    public function __construct(
        public bool $refused,
        public ?string $status,
        public ?string $reason,
        public ?string $error,
        public ?string $action = null
    ) {
    }

    /** Nothing was sent (not shaped like an address, or nothing refusable). */
    public static function skipped(): self
    {
        return new self(false, null, null, null);
    }
}
