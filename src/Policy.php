<?php

declare(strict_types=1);

namespace EmailValidationOrg\ContaoBundle;

/**
 * The API's five public statuses and which of them a form may refuse. `valid`
 * is never refused. A form refuses `invalid` and `disposable` unless the
 * settings say otherwise, and with "stop on remove" also every address whose
 * action is `remove` (a known spam trap or complainer is `valid` with `remove`).
 */
final class Policy
{
    /** The API vocabulary: `statuses`. */
    public const STATUSES = ['valid', 'invalid', 'catch_all', 'unknown', 'disposable'];
    public const REFUSABLE = ['invalid', 'disposable', 'catch_all', 'unknown'];
    /** What an answer says to do with the address (the API vocabulary: `actions`). */
    public const ACTIONS = ['send', 'send_with_caution', 'remove', 'retry_later'];
    public const DEFAULT_REFUSED = ['invalid', 'disposable'];
    /** `unknown` reasons that are our side's: a failed check, never a refusal. */
    public const OUR_SIDE_REASONS = ['timeout', 'internal_error'];

    /**
     * The statuses an option refuses: a comma-separated string or a list,
     * in REFUSABLE's order, without repeats; anything else (a typo, `valid`) is
     * left out. Null is the default; '' or [] refuses none.
     *
     * @return list<string>
     */
    public static function refused(mixed $option): array
    {
        if ($option === null) {
            return self::DEFAULT_REFUSED;
        }
        if (is_string($option)) {
            $option = explode(',', $option);
        }
        if (!is_array($option)) {
            return self::DEFAULT_REFUSED;
        }
        $wanted = [];
        foreach ($option as $item) {
            if (is_string($item)) {
                $wanted[] = strtolower(trim($item));
            }
        }
        return array_values(array_filter(self::REFUSABLE, static fn (string $s): bool => in_array($s, $wanted, true)));
    }

    /**
     * A value shaped like an address: something before the last @, and after it
     * a domain with a dot and no spaces. Only those are sent. What stands
     * before the @ is our API's to judge: `"a@b"@example.com` is an address,
     * and a form's own rules let it through.
     */
    public static function looksLikeAddress(#[\SensitiveParameter] string $email): bool
    {
        return strlen($email) <= 254 && preg_match('/\A.+@[^@\s.][^@\s]*\.[^@\s]+\z/su', $email) === 1;
    }

    /**
     * The name an address is kept and compared under: trimmed, before the last @ only A to Z in lower case, the domain
     * in lower case but for its characters from U+0530 on (without U+1E00 to U+1EFF), which stay as typed. A domain
     * with a final sigma, or not in NFC, stays as typed, with a space after it. Without mbstring, so does one that is
     * not ASCII.
     */
    public static function fold(#[\SensitiveParameter] string $email): string
    {
        $text = trim($email);
        $at = strrpos($text, '@');
        $at = $at === false ? 0 : $at + 1;
        $name = strtr(substr($text, 0, $at), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
        $typed = substr($text, $at);
        if (!function_exists('mb_strtolower')) {
            return $name . (preg_match('/[\x80-\xff]/', $typed) === 1 ? $typed . ' ' : strtr($typed, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'));
        }
        $domain = preg_replace_callback('/[^\x{0530}-\x{1DFF}\x{1F00}-\x{10FFFF}]+/u', static fn (array $part): string => mb_strtolower($part[0], 'UTF-8'), $typed);
        if ($domain === null) {
            // no valid UTF-8
            return $name . $typed . ' ';
        }
        $loose = class_exists(\Normalizer::class)
            ? !\Normalizer::isNormalized($domain, \Normalizer::FORM_C)
            : preg_match('/\p{M}/u', $domain) === 1;
        $own = $loose || strpos($domain, "\u{03C2}") !== false;
        return $name . ($own ? $typed . ' ' : $domain);
    }

    /** Booleans as settings give them: true, 1, '1', 'true', 'yes', 'on'. */
    public static function flag(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value === 1;
        }
        return is_string($value) && in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
    }
}
