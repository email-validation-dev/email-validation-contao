<?php

declare(strict_types=1);

namespace EmailValidationOrg\ContaoBundle;

/**
 * The bundle's settings as the container resolved them (EmailValidationOrgContaoBundle::configure() names and checks
 * each): read on the server only.
 */
final class Settings
{
    /** Our two API hosts: the key never goes anywhere else. */
    public const HOSTS = ['us' => 'https://api.email-validation.org', 'eu' => 'https://api-eu.email-validation.org'];
    public const DEFAULT_VISITOR_LIMIT = 20;
    public const DEFAULT_SITE_LIMIT = 500;

    /** @param array<string, mixed> $values */
    public function __construct(#[\SensitiveParameter] private array $values)
    {
    }

    public function apiKey(): string
    {
        $key = $this->values['api_key'] ?? null;
        return is_string($key) ? trim($key) : '';
    }

    public function hasKey(): bool
    {
        return $this->apiKey() !== '';
    }

    /**
     * The region a setting names. Not set is `us`; `us` and `eu` count in any case, with spaces around. '' for any
     * other value, a blank one too: then nothing is checked.
     */
    public static function evRegion(mixed $value): string
    {
        if ($value === null) {
            return 'us';
        }
        $named = is_string($value) ? strtolower(trim($value)) : '';
        return in_array($named, ['us', 'eu'], true) ? $named : '';
    }

    /** The API host: the EU one for region `eu`, the US one for `us` or none, '' for any other region. */
    public function host(): string
    {
        return self::HOSTS[self::evRegion($this->values['region'] ?? null)] ?? '';
    }

    /** @return list<string> */
    public function refused(): array
    {
        return Policy::refused($this->values['refuse'] ?? null);
    }

    /** Refuse also every address whose action is `remove`; absent means off. */
    public function stopOnRemove(): bool
    {
        return Policy::flag($this->values['stop_on_remove'] ?? false);
    }

    public function failClosed(): bool
    {
        return Policy::flag($this->values['fail_closed'] ?? false);
    }

    public function visitorLimit(): int
    {
        return $this->values['visitor_limit'] ?? self::DEFAULT_VISITOR_LIMIT;
    }

    public function siteLimit(): int
    {
        return $this->values['site_limit'] ?? self::DEFAULT_SITE_LIMIT;
    }

    /** Whether a place is checked: `forms`, `members` or `newsletter` (on unless switched off). */
    public function checks(string $place): bool
    {
        return Policy::flag($this->values[$place] ?? true);
    }
}
