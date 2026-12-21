<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\TrustedProxies;
use PHPUnit\Framework\TestCase;

/**
 * Who may say who the client is.
 *
 * The forwarded header is the client's address only when the proxy in front wrote it.
 * Named proxies win; on the platform that is the only way in, the platform is trusted by
 * default; anywhere else the header is left alone.
 */
final class TrustedProxiesTest extends TestCase
{
    public function test_a_named_proxy_is_the_only_one_trusted(): void
    {
        $this->assertSame(['10.0.0.1', '10.0.0.2'], TrustedProxies::at(' 10.0.0.1 , 10.0.0.2 ', false));
        $this->assertSame(['10.0.0.1'], TrustedProxies::at('10.0.0.1', true));
    }

    public function test_an_explicit_star_is_kept(): void
    {
        $this->assertSame('*', TrustedProxies::at('*', false));
        $this->assertSame('*', TrustedProxies::at('*', true));
    }

    public function test_the_platform_proxy_is_trusted_when_nothing_is_named(): void
    {
        $this->assertSame('*', TrustedProxies::at(null, true));
        $this->assertSame('*', TrustedProxies::at('', true));
    }

    public function test_no_proxy_is_trusted_on_a_host_that_names_none(): void
    {
        $this->assertSame([], TrustedProxies::at(null, false));
        $this->assertSame([], TrustedProxies::at('  ', false));
    }
}
