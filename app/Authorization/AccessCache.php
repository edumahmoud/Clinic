<?php

declare(strict_types=1);

namespace App\Authorization;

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
    /** @var array<string, bool> */
    public array $memberships = [];

    /** @var array<string, array{roles: array<int, string>, capabilities: array<int, string>}> */
    public array $grants = [];

    /** @var array<string, string|null> */
    public array $providerStatus = [];

    public function flush(): void
    {
        $this->memberships = [];
        $this->grants = [];
        $this->providerStatus = [];
    }
}
