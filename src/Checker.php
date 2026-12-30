<?php

declare(strict_types=1);

namespace EmailValidationOrg\ContaoBundle;

use EmailValidationOrg\ContaoBundle\Api\ApiException;
use EmailValidationOrg\ContaoBundle\Api\Client;
use EmailValidationOrg\ContaoBundle\Store\Store;

/**
 * One check of an address someone typed into a form (POST /v1/validate) and
 * the decision the settings make of it.
 *
 * A person waits for it, so it is one request with the API's shortest budget
 * (5 s) and at most Client::CHECK_WIRE_S (7 s) on the wire, never retried. It
 * fails open: a check that cannot be made (no key, the API slow or out of
 * reach, no credits, a refused key, a region that is neither us nor eu) lets
 * the form through, unless fail_closed is on. Nothing is sent for a value not shaped like an address (the form's
 * own email element answers that), nor when nothing could be refused. A check
 * that failed is not sent again in the same request, and after a timeout or no
 * connection none is sent in it.
 *
 * An answer is kept for a day in the store (entry: HMAC-SHA-256, keyed with a
 * secret derived from the API key, of the host and the normalised address,
 * never the address; `unknown` is not kept), so a visitor who sends the form
 * again, or corrects another field, costs one credit. Checks are counted per clock hour as they are sent
 * (a call that then fails and a free answer count too; a kept answer does
 * not): one visitor (an IPv4 address or an IPv6 /64) at most
 * Settings::visitorLimit(), all visitors together at most
 * Settings::siteLimit(). Beyond a limit nothing is sent and the form goes
 * through (even with fail_closed: many visitors can share one address behind
 * a proxy, and a limit must not become a way to shut sign-up). Once the site's
 * limit is reached nothing more is written that hour. Trusted people (visitor
 * null: the command line) count toward
 * neither limit. A store that fails never breaks a form: nothing is
 * sent while it fails (the limits cannot be kept) and the check counts as one
 * that could not be made (`cache_error`: fail open, or refused with
 * fail_closed).
 */
class Checker
{
    public const CACHE_SECONDS = 86400;
    /** Every entry's prefix; the rest of the name is a keyed hash. */
    public const PREFIX = 'evorg_';
    /** A failed check stands this long, so a process that lives on tries again. */
    private const FAILED_SECONDS = 30;
    /** A counter outlives its clock hour by an hour. */
    private const COUNT_SECONDS = 7200;

    /** @var array<string, array{0: string, 1: ?string, 2: ?string}> this request's answers */
    private array $memo = [];
    /** @var array<string, array{0: string, 1: int}> failed checks: the error code and until when it stands */
    private array $failed = [];
    /** @var array{0: string, 1: int}|null set when the API did not answer: no more tries until then */
    private ?array $down = null;
    /** Set when the store failed in this request: no check is sent. */
    private bool $storeDown = false;
    /** @var \Closure(): int */
    private \Closure $clock;

    public function __construct(
        private Settings $settings,
        private Client $client,
        private Store $store,
        private Logger $log,
        #[\SensitiveParameter] private string $hashKey,
        ?\Closure $clock = null
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * @param list<string> $refused
     *   The statuses to refuse (Policy::refused()).
     * @param bool $stopOnRemove
     *   Refuse also every address whose action is `remove`, never an `unknown`.
     * @param bool $failClosed
     *   Refuse the address when the check cannot be made.
     * @param string|null $visitor
     *   Who caused the check (an IP address, or 'unknown'); null for a trusted
     *   person, who is counted toward no limit.
     */
    public function check(#[\SensitiveParameter] string $email, array $refused, bool $stopOnRemove, bool $failClosed, ?string $visitor): Outcome
    {
        $email = trim($email);
        if (!Policy::looksLikeAddress($email) || ($refused === [] && !$stopOnRemove)) {
            // not an address, or nothing could be refused: no credit is spent
            return Outcome::skipped();
        }
        $entry = self::PREFIX . 'r_' . $this->keyedHash($this->settings->host() . '|' . Policy::fold($email));
        $answer = $this->memo[$entry] ?? $this->cached($entry);
        if ($answer === null && $this->storeDown) {
            return new Outcome($failClosed, null, null, 'cache_error');
        }
        if ($answer === null && ($error = $this->standing($entry)) !== null) {
            // failed once in this request: not sent again, so a person waits at most
            // one check's time
            return new Outcome($failClosed, null, null, $error);
        }
        if ($answer === null) {
            if (!$this->settings->hasKey()) {
                return new Outcome($failClosed, null, null, 'missing_key');
            }
            if ($this->settings->host() === '') {
                // said once a request; no address and not the value
                $this->log->warning('email-validation.org: addresses are not checked: the region is neither us nor eu. In config/config.yaml, set email_validation_org: region.');
                $this->down = ['bad_region', ($this->clock)() + self::FAILED_SECONDS];
                return new Outcome($failClosed, null, null, 'bad_region');
            }
            try {
                $limited = $this->admit($visitor);
            } catch (\Throwable $e) {
                $this->storeFailed($e);
                return new Outcome($failClosed, null, null, 'cache_error');
            }
            if ($limited !== null) {
                // never refuses, even with fail_closed (see the class comment)
                return new Outcome(false, null, null, $limited);
            }
            try {
                $result = $this->client->validate($email);
            } catch (ApiException $e) {
                $this->log->warning('email-validation.org: a check could not be made: ' . $e->summary() . '.');
                $until = ($this->clock)() + self::FAILED_SECONDS;
                $this->failed[$entry] = [$e->errorCode, $until];
                if ($e->status === 0 && in_array($e->errorCode, ['timeout', 'connection_error'], true)) {
                    $this->down = [$e->errorCode, $until];
                }
                return new Outcome($failClosed, null, null, $e->errorCode);
            }
            $status = in_array($result['status'], Policy::STATUSES, true) ? $result['status'] : 'unknown';
            $reason = isset($result['reason']) && is_string($result['reason']) ? $result['reason'] : null;
            $action = in_array($result['action'] ?? null, Policy::ACTIONS, true) ? $result['action'] : null;
            $answer = [$status, $reason, $action];
            $this->memo[$entry] = $answer;
            if ($status !== 'unknown') {
                try {
                    $this->store->set($entry, ['s' => $status, 'r' => $reason, 'a' => $action], self::CACHE_SECONDS);
                } catch (\Throwable $e) {
                    // the answer stands; it is only not kept
                    $this->storeFailed($e);
                }
            }
        }
        [$status, $reason, $action] = $answer;
        if ($status === 'unknown' && in_array($reason, Policy::OUR_SIDE_REASONS, true)) {
            // our side ran out of time or failed: not an answer about the address
            return new Outcome($failClosed, $status, $reason, $reason, $action);
        }
        $stop = in_array($status, $refused, true) || ($stopOnRemove && $action === 'remove' && $status !== 'unknown');
        return new Outcome($stop, $status, $reason, null, $action);
    }

    /** Forgets what this request learned (a server that keeps PHP running between requests). */
    public function reset(): void
    {
        $this->memo = [];
        $this->failed = [];
        $this->down = null;
        $this->storeDown = false;
    }

    /** The error of a check that failed a moment ago, for this address or because the API did not answer at all. */
    private function standing(string $entry): ?string
    {
        foreach ([$this->failed[$entry] ?? null, $this->down] as $failure) {
            if ($failure !== null && ($this->clock)() < $failure[1]) {
                return $failure[0];
            }
        }
        return null;
    }

    /**
     * The visitor an IP address stands for: an IPv4 address itself, an IPv6
     * address's /64, an IPv4-mapped IPv6 address its IPv4 address. Anything
     * else is one shared visitor.
     */
    public static function visitorBucket(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return $ip;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $packed = inet_pton($ip);
            if ($packed !== false && strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
                return (string) inet_ntop(substr($packed, 12));
            }
            if ($packed !== false) {
                return bin2hex(substr($packed, 0, 8)) . '::/64';
            }
        }
        return 'unknown';
    }

    /**
     * Counts one check about to be sent against the hour's limits: null when it may be
     * sent, else why not (`visitor_limit`, `site_limit`). The site's count is
     * read first: once it is full nothing is written at all.
     */
    private function admit(?string $visitor): ?string
    {
        if ($visitor === null) {
            return null;
        }
        $hour = intdiv(($this->clock)(), 3600);
        $siteLimit = $this->settings->siteLimit();
        $siteEntry = self::PREFIX . 's_' . $this->keyedHash('site|' . $hour);
        if ($siteLimit > 0 && $this->current($siteEntry) >= $siteLimit) {
            return 'site_limit';
        }
        $visitorLimit = $this->settings->visitorLimit();
        $visitorEntry = null;
        if ($visitorLimit > 0) {
            $visitorEntry = self::PREFIX . 'v_' . $this->keyedHash('visitor|' . self::visitorBucket($visitor) . '|' . $hour);
            $n = $this->count($visitorEntry);
            if ($n > $visitorLimit) {
                if ($n === $visitorLimit + 1) {
                    // once per visitor and hour, without the address
                    $this->log->warning('email-validation.org: a visitor reached the limit of ' . $visitorLimit . ' checks this hour; their forms go through unchecked until the hour ends. Behind a reverse proxy, set `framework.trusted_proxies` (TRUSTED_PROXIES) so Contao sees each visitor\'s own address.');
                }
                return 'visitor_limit';
            }
        }
        if ($siteLimit > 0) {
            $n = $this->count($siteEntry);
            if ($n > $siteLimit) {
                if ($visitorEntry !== null) {
                    // not sent: the visitor's count is given back
                    $this->store->set($visitorEntry, max(0, $this->current($visitorEntry) - 1), self::COUNT_SECONDS);
                }
                return 'site_limit';
            }
            if ($n === $siteLimit) {
                $this->log->warning('email-validation.org: the site reached its limit of ' . $siteLimit . ' checks this hour; forms go through unchecked until the hour ends.');
            }
        }
        return null;
    }

    /**
     * Adds one to a counter of this hour and returns the new count. The store
     * has no atomic increment here: checks that arrive at the same instant can
     * pass a limit by a few.
     */
    private function count(string $entry): int
    {
        $n = $this->current($entry);
        if ($n === PHP_INT_MAX) {
            return $n;
        }
        ++$n;
        $this->store->set($entry, $n, self::COUNT_SECONDS);
        return $n;
    }

    /** A counter: 0 when absent, PHP_INT_MAX when it is not a count. */
    private function current(string $entry): int
    {
        $n = $this->store->get($entry);
        if ($n === null) {
            return 0;
        }
        return is_int($n) && $n >= 0 ? $n : PHP_INT_MAX;
    }

    /**
     * An entry's name: HMAC-SHA-256 keyed with a secret derived from the API
     * key, so an entry cannot be matched to a guessed address or IP address
     * without that key.
     */
    private function keyedHash(#[\SensitiveParameter] string $value): string
    {
        return hash_hmac('sha256', $value, $this->hashKey !== '' ? $this->hashKey : 'email-validation-org');
    }

    /**
     * The store failed (a database or memcached error). Logged once per request with the exception's class only (its
     * message can hold a host or a query), never thrown at the form.
     */
    private function storeFailed(\Throwable $e): void
    {
        if (!$this->storeDown) {
            $this->log->warning('email-validation.org: the cache store failed (' . get_class($e) . '); addresses are not checked while it fails.');
        }
        $this->storeDown = true;
    }

    /** @return array{0: string, 1: ?string, 2: ?string}|null */
    private function cached(string $entry): ?array
    {
        if ($this->storeDown) {
            return null;
        }
        try {
            $data = $this->store->get($entry);
        } catch (\Throwable $e) {
            $this->storeFailed($e);
            return null;
        }
        if (!is_array($data) || !isset($data['s']) || !in_array($data['s'], Policy::STATUSES, true)) {
            return null;
        }
        $answer = [
            $data['s'],
            isset($data['r']) && is_string($data['r']) ? $data['r'] : null,
            in_array($data['a'] ?? null, Policy::ACTIONS, true) ? $data['a'] : null,
        ];
        $this->memo[$entry] = $answer;
        return $answer;
    }
}
