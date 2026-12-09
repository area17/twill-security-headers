<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

/**
 * Expect-CT and X-XSS-Protection are obsolete (browsers dropped the first; the second is deprecated and can open
 * vulnerabilities in old browsers), so the module no longer has them.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('twill_sec_head', function (Blueprint $table) {
            $table->dropColumn([
                'expect_ct_enabled',
                'expect_ct',
                'xss_protection_policy_enabled',
                'xss_protection_policy',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('twill_sec_head', function (Blueprint $table) {
            $table->boolean('expect_ct_enabled')->default(false);
            $table->text('expect_ct')->nullable();
            $table->boolean('xss_protection_policy_enabled')->default(false);
            $table->text('xss_protection_policy')->nullable();
        });
    }
};
