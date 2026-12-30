<?php

declare(strict_types=1);

namespace EmailValidationOrg\ContaoBundle\Store;

/**
 * Where the extension keeps answers and counters for a while. Every entry name
 * starts with Checker::PREFIX and the rest is a keyed hash.
 */
interface Store
{
    /**
     * The value kept under $cid, null when there is none or it has expired.
     * Throws when the store fails.
     */
    public function get(string $cid): mixed;

    /** Keeps $value under $cid for $seconds. Throws when the store fails. */
    public function set(string $cid, mixed $value, int $seconds): void;
}
