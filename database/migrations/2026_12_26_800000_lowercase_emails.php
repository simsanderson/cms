<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('users')->get(['id', 'email']) as $user) {
            $lower = mb_strtolower(trim($user->email));

            // Two accounts differing only in capitals are left alone for a person to sort out.
            if ($lower !== $user->email && ! DB::table('users')->where('id', '!=', $user->id)->whereRaw('lower(email) = ?', [$lower])->exists()) {
                DB::table('users')->where('id', $user->id)->update(['email' => $lower]);
            }
        }
    }

    public function down(): void {}
};
