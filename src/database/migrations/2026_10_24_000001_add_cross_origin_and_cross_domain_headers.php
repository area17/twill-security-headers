<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

/**
 * Cross-Origin-Opener-Policy, Cross-Origin-Resource-Policy, Cross-Origin-Embedder-Policy and
 * X-Permitted-Cross-Domain-Policies. The column default is the header's value, so a row that already exists gets a
 * working value at once. Only X-Permitted-Cross-Domain-Policies starts on for existing rows; COOP, CORP and COEP start
 * off, because they can break popups, images and scripts loaded from other sites. New installs get COOP on through
 * the repository's generate().
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('twill_sec_head', function (Blueprint $table) {
            $table->boolean('cross_origin_opener_policy_enabled')->default(false);
            $table
                ->string('cross_origin_opener_policy')
                ->nullable()
                ->default('same-origin');

            $table->boolean('cross_origin_resource_policy_enabled')->default(false);
            $table
                ->string('cross_origin_resource_policy')
                ->nullable()
                ->default('same-site');

            $table->boolean('cross_origin_embedder_policy_enabled')->default(false);
            $table
                ->string('cross_origin_embedder_policy')
                ->nullable()
                ->default('require-corp');

            $table->boolean('x_permitted_cross_domain_policies_enabled')->default(true);
            $table
                ->string('x_permitted_cross_domain_policies')
                ->nullable()
                ->default('none');
        });
    }

    public function down(): void
    {
        Schema::table('twill_sec_head', function (Blueprint $table) {
            $table->dropColumn([
                'cross_origin_opener_policy_enabled',
                'cross_origin_opener_policy',
                'cross_origin_resource_policy_enabled',
                'cross_origin_resource_policy',
                'cross_origin_embedder_policy_enabled',
                'cross_origin_embedder_policy',
                'x_permitted_cross_domain_policies_enabled',
                'x_permitted_cross_domain_policies',
            ]);
        });
    }
};
