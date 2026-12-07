<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Services\TwillSecurityHeaders;
use A17\TwillSecurityHeaders\Support\Facades\TwillSecurityHeaders as TwillSecurityHeadersFacade;
use A17\TwillSecurityHeaders\Tests\TestCase;
use Illuminate\Foundation\Application;
use Orchestra\Testbench\Attributes\DefineEnvironment;

/**
 * Commit 14 (Grace ANT-272 finding 5): the service is one shared instance even with
 * `twill-security-headers.enabled` off. Today the singleton is bound only inside boot(),
 * which skips everything when disabled, so security_headers() builds a new instance per
 * call and a page calling nonce() twice gets two different values.
 */
class DisabledSharedInstanceTest extends TestCase
{
    private bool $disabled = false;

    /**
     * Testbench runs #[DefineEnvironment] methods before defineEnvironment(), whose base sets
     * enabled=true, so the attribute only raises a flag and the override is applied last.
     */
    protected function disablePackage(Application $app): void
    {
        $this->disabled = true;
    }

    /** @param Application $app */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        if ($this->disabled) {
            $app["config"]->set("twill-security-headers.enabled", false);
        }
    }

    /** Guard: the environment method really turns the package off for these tests. */
    #[DefineEnvironment("disablePackage")]
    public function test_guard_the_package_is_disabled(): void
    {
        $this->assertFalse(config("twill-security-headers.enabled"));
    }

    #[DefineEnvironment("disablePackage")]
    public function test_disabled_service_is_bound(): void
    {
        $this->assertTrue(app()->bound(TwillSecurityHeaders::class));
    }

    #[DefineEnvironment("disablePackage")]
    public function test_disabled_container_returns_the_same_instance_twice(): void
    {
        $this->assertSame(
            app(TwillSecurityHeaders::class),
            app(TwillSecurityHeaders::class),
        );
    }

    #[DefineEnvironment("disablePackage")]
    public function test_disabled_helper_returns_the_container_instance(): void
    {
        $this->assertSame(app(TwillSecurityHeaders::class), security_headers());
    }

    #[DefineEnvironment("disablePackage")]
    public function test_disabled_helper_returns_the_same_instance_on_every_call(): void
    {
        $this->assertSame(security_headers(), security_headers());
    }

    #[DefineEnvironment("disablePackage")]
    public function test_disabled_helper_returns_the_facade_instance(): void
    {
        $this->assertSame(
            TwillSecurityHeadersFacade::getFacadeRoot(),
            security_headers(),
        );
    }

    #[DefineEnvironment("disablePackage")]
    public function test_disabled_nonce_is_stable_across_calls(): void
    {
        $first = security_headers()->nonce();

        $this->assertSame(32, strlen($first));
        $this->assertSame($first, security_headers()->nonce());
    }

    #[DefineEnvironment("disablePackage")]
    public function test_disabled_helper_nonce_is_the_csp_nonce(): void
    {
        $this->assertSame(csp_nonce(), security_headers()->nonce());
    }

    /** Guard, not RED: enabled keeps today's behaviour (see HelperSharedInstanceTest). */
    public function test_guard_enabled_helper_returns_the_same_container_instance(): void
    {
        $this->assertTrue(config("twill-security-headers.enabled"));
        $this->assertSame(app(TwillSecurityHeaders::class), security_headers());
        $this->assertSame(security_headers(), security_headers());
    }

    /** Guard, not RED: enabled nonce is stable across calls today. */
    public function test_guard_enabled_nonce_is_stable_across_calls(): void
    {
        $first = security_headers()->nonce();

        $this->assertSame(32, strlen($first));
        $this->assertSame($first, security_headers()->nonce());
        $this->assertSame($first, csp_nonce());
    }
}
