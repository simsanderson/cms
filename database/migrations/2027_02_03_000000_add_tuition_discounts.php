<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tuition_discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Empty: every term.
            $table->foreignId('term_id')->nullable()->constrained('academy_terms')->cascadeOnDelete();
            $table->float('percent')->nullable();
            $table->bigInteger('amount')->nullable();
            $table->string('reason', 200);
            $table->string('code', 40)->nullable();
            $table->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('discount_codes', fn (Blueprint $table) => $table->boolean('tuition')->default(false));
    }

    public function down(): void
    {
        Schema::dropIfExists('tuition_discounts');
        Schema::table('discount_codes', fn (Blueprint $table) => $table->dropColumn('tuition'));
    }
};
