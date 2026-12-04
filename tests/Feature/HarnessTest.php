<?php

namespace A17\TwillSecurityHeaders\Tests\Feature;

use A17\TwillSecurityHeaders\Tests\TestCase;
use A17\TwillSecurityHeaders\Models\TwillSecurityHeader;
use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class HarnessTest extends TestCase
{
    public function test_package_migrations_run(): void
    {
        $this->assertTrue(Schema::hasTable("twill_sec_head"));
        $this->assertTrue(Schema::hasTable("twill_users"));
    }

    public function test_package_routes_are_registered(): void
    {
        $this->assertTrue(
            Route::has("twill.twillSecurityHeaders.redirectToEdit"),
        );
    }

    public function test_superadmin_gets_a_real_200_on_the_headers_form(): void
    {
        $this->actingAsTwillUser(true);

        $id = (new TwillSecurityHeaderRepository(
            new TwillSecurityHeader(),
        ))->theOnlyOne()->id;
        $url = route("twill.twillSecurityHeaders.edit", [
            "twillSecurityHeader" => $id,
        ]);

        $this->get(
            route("twill.twillSecurityHeaders.redirectToEdit"),
        )->assertRedirect(
            route("twill.twillSecurityHeaders.show", [
                "twillSecurityHeader" => $id,
            ]),
        );

        $this->get($url)
            ->assertOk()
            ->assertSee("twillSecurityHeaders/" . $id, false);
    }

    public function test_guest_is_redirected_to_the_twill_login(): void
    {
        $this->get(
            route("twill.twillSecurityHeaders.redirectToEdit"),
        )->assertRedirect(route("twill.login"));
    }
}
