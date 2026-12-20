<?php

declare(strict_types=1);

namespace App\Authorization;

use Illuminate\Http\Request;

/**
 * What this request already asked the database about who may do what.
 *
 * A page checks the same person against the same clinic several times - the route
 * middleware, the gate, the shell, the component - and each check used to run the same
 * three queries again. The answers cannot change inside one request, so they are kept
 * here and dropped when the request ends; a write to the grants calls flush().
 */
final class AccessCache
{
    private const KEY = 'access-cache';

    /** @var array<string, bool> */
    public array $memberships = [];

    /** @var array<string, array{roles: array<int, string>, capabilities: array<int, string>}> */
    public array $grants = [];

    /** @var array<string, string|null> */
    public array $providerStatus = [];

    /**
     * The store this request is using: a request that has not asked anything yet gets a
     * fresh one, and a new request never inherits the answers of the one before it.
     */
    public static function for(Request $request): self
    {
        $cache = $request->attributes->get(self::KEY);

        if (! $cache instanceof self) {
            $cache = new self;
            $request->attributes->set(self::KEY, $cache);
        }

        return $cache;
    }

    public function flush(): void
    {
        $this->memberships = [];
        $this->grants = [];
        $this->providerStatus = [];
    }
}
