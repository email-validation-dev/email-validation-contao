<?php

declare(strict_types=1);

namespace EmailValidationOrg\ContaoBundle;

use EmailValidationOrg\ContaoBundle\Api\Client;
use EmailValidationOrg\ContaoBundle\Store\Store;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the forms, the member modules and the newsletter module all call. Never throws: an error of the bundle's own
 * lets the address through.
 */
final class Guard
{
    private ?Checker $checker = null;

    public function __construct(
        private Settings $settings,
        private Client $client,
        private Store $store,
        private Logger $log,
        private RequestStack $requests,
        private TranslatorInterface $translator,
        private ?\Closure $clock = null
    ) {
    }

    /** Forgets this request's answers and failures (a server that keeps PHP running between requests). */
    public function reset(): void
    {
        $this->checker?->reset();
    }

    /**
     * The message to show when an address someone typed is refused, null when it goes through.
     *
     * @param string $place `forms`, `members` or `newsletter`: checked only while its setting is on
     */
    public function refusal(#[\SensitiveParameter] string $email, string $place): ?string
    {
        try {
            if (!$this->settings->checks($place) || !$this->check($email)->refused) {
                return null;
            }
            return $this->translator->trans('refused', [], 'EmailValidationOrg');
        } catch (\Throwable $e) {
            // never a broken form; no trace: it could hold the address
            $this->log->warning('email-validation.org: a check failed (' . get_class($e) . '); the address was let through.');
            return null;
        }
    }

    /** One check for the site's own code: the decision and the API's answer. */
    public function check(#[\SensitiveParameter] string $email): Outcome
    {
        $this->checker ??= new Checker(
            $this->settings,
            $this->client,
            $this->store,
            $this->log,
            self::hashKey($this->settings->apiKey()),
            $this->clock
        );
        $request = $this->requests->getMainRequest();
        return $this->checker->check(
            $email,
            $this->settings->refused(),
            $this->settings->stopOnRemove(),
            $this->settings->failClosed(),
            // no request: the command line, which counts toward no limit
            $request === null ? null : ($request->getClientIp() ?? 'unknown')
        );
    }

    /** The entries' HMAC key: derived from the API key. */
    private static function hashKey(#[\SensitiveParameter] string $apiKey): string
    {
        return $apiKey === '' ? '' : hash('sha256', 'email-validation-org cache|' . $apiKey);
    }
}
