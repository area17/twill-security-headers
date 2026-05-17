<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSriAssetsTable extends Migration
{
    public function up(): void
    {
        Schema::create('sri_assets', function (Blueprint $table) {
            createDefaultTableFields($table);

            $table->string('alias', 120)->unique();
            // kind + upstream_url are nullable so Twill's two-step create flow
            // (modal collects just `alias`, then full form fills the rest) doesn't
            // hit a NOT NULL violation between the create and the first save.
            $table->string('kind', 16)->nullable();
            $table->text('upstream_url')->nullable();

            // Advisory metadata: the package no longer interprets `scanner_profile`,
            // but the column stays so a host's safety-checker closure can read it.
            $table->string('scanner_profile', 16)->default('strict');
            $table->unsignedSmallInteger('poll_interval_minutes')->nullable();
            $table->unsignedInteger('max_bytes')->nullable();

            $table->string('current_hash', 103)->nullable();
            $table->string('current_path', 255)->nullable();
            $table->unsignedInteger('current_bytes')->nullable();
            $table->string('current_content_type', 120)->nullable();

            $table->string('pending_hash', 103)->nullable();
            $table->string('pending_path', 255)->nullable();
            $table->json('pending_diff_summary')->nullable();

            $table->string('status', 16)->default('new');

            $table->timestamp('last_fetched_at')->nullable();
            $table->timestamp('last_changed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedSmallInteger('consecutive_failures')->default(0);

            // Host-pluggable safety-check verdict from the most recent fetch where the
            // hash actually changed. `last_check_safe = NULL` means no check has run yet
            // (either no checker registered, or this row hasn't seen a hash rotation).
            $table->boolean('last_check_safe')->nullable();
            $table->text('last_check_message')->nullable();
            $table->timestamp('last_checked_at')->nullable();

            $table
                ->integer('position')
                ->unsigned()
                ->nullable();

            $table->index('status');
            $table->index('last_fetched_at');
        });

        // The Security Headers singleton row gets a global toggle column that controls
        // SRI for the whole site (rendered tags drop integrity/crossorigin when off).
        Schema::table('twill_sec_head', function (Blueprint $table) {
            $table
                ->boolean('sri_enabled')
                ->default(true)
                ->after('unwanted_headers');
        });
    }

    public function down(): void
    {
        Schema::table('twill_sec_head', function (Blueprint $table) {
            $table->dropColumn('sri_enabled');
        });

        Schema::dropIfExists('sri_assets');
    }
}
