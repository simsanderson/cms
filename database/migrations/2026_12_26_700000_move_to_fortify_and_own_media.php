<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
        });

        // Keeps two-step sign-in on for those who had it: the same secret, stored the new way.
        // The old backup codes were one-way hashes, so new ones are made (profile screen).
        if (Schema::hasColumn('users', 'app_authentication_secret')) {
            foreach (DB::table('users')->whereNotNull('app_authentication_secret')->get(['id', 'app_authentication_secret']) as $user) {
                DB::table('users')->where('id', $user->id)->update([
                    'two_factor_secret' => Crypt::encrypt(Crypt::decryptString($user->app_authentication_secret)),
                    'two_factor_recovery_codes' => Crypt::encrypt(json_encode([])),
                    'two_factor_confirmed_at' => now(),
                ]);
            }

            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn(['app_authentication_secret', 'app_authentication_recovery_codes']);
            });
        }

        Schema::rename('curator', 'media');
    }

    public function down(): void
    {
        Schema::rename('media', 'curator');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);
        });
    }
};
