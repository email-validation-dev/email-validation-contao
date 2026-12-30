<?php

declare(strict_types=1);

namespace EmailValidationOrg\ContaoBundle;

use Psr\Log\LoggerInterface;

/**
 * The bundle's log lines, as errors in Contao's own channel: the back end's "System log" shows them, and the
 * production log file keeps them (it drops warnings). Every line holds an error code, an HTTP status, a request id or
 * an exception's class; never an address, an IP address or the key.
 */
class Logger
{
    public function __construct(private ?LoggerInterface $logger = null)
    {
    }

    public function warning(string $message): void
    {
        $this->logger?->error($message);
    }
}
