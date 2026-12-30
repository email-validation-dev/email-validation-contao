<?php

declare(strict_types=1);

namespace EmailValidationOrg\ContaoBundle\Store;

use Psr\Cache\CacheItemPoolInterface;

/** The Store on the site's cache pool `cache.app` (files under var/cache/ unless the site says otherwise). */
final class CachePoolStore implements Store
{
    public function __construct(private CacheItemPoolInterface $pool)
    {
    }

    public function get(string $cid): mixed
    {
        $item = $this->pool->getItem($cid);
        return $item->isHit() ? $item->get() : null;
    }

    public function set(string $cid, mixed $value, int $seconds): void
    {
        // Symfony's pools answer false rather than throwing
        if (!$this->pool->save($this->pool->getItem($cid)->set($value)->expiresAfter($seconds))) {
            throw new \RuntimeException('The cache pool could not be written.');
        }
    }
}
