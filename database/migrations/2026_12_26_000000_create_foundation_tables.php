<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_levels', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('rank')->default(0);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('member');
            $table->foreignId('member_level_id')->nullable()->constrained()->nullOnDelete();
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
        });

        // Churches, chapters and other group accounts: the account stays when its people change.
        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('member_level_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('group_user', function (Blueprint $table) {
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['group_id', 'user_id']);
        });

        Schema::create('connected_sites', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('url')->unique();
            $table->text('outbound_token');              // what we send to them (encrypted)
            $table->string('inbound_token_hash', 64)->unique(); // what they send to us (hashed)
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::create('circles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('circle_connected_site', function (Blueprint $table) {
            $table->foreignId('circle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('connected_site_id')->constrained()->cascadeOnDelete();
            $table->primary(['circle_id', 'connected_site_id']);
        });

        Schema::create('pairing_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code_hash', 64)->unique();
            $table->timestamp('expires_at')->useCurrent();
        });

        // Who may administer which connected sites: everything, one circle, or one site.
        Schema::create('site_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('all_sites')->default(false);
            $table->foreignId('circle_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('connected_site_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['site_grants', 'pairing_codes', 'circle_connected_site', 'circles', 'connected_sites', 'group_user', 'groups'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('member_level_id');
            $table->dropColumn(['role', 'app_authentication_secret', 'app_authentication_recovery_codes']);
        });

        Schema::dropIfExists('member_levels');
    }
};
