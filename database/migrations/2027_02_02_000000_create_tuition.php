<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tuition_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->nullable()->constrained('academy_terms')->nullOnDelete();
            $table->string('kind', 10);
            // What made it by itself (a class, a term, an order), so it is made once. Empty when staff typed it.
            $table->string('source', 40)->nullable();
            $table->string('description', 250);
            // In the smallest coin. What is owed adds, what was paid or forgiven takes away.
            $table->bigInteger('amount');
            $table->string('method', 10)->nullable();
            $table->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'term_id', 'source']);
        });

        Schema::table('users', fn (Blueprint $table) => $table->timestamp('tuition_reminded_at')->nullable());
    }

    public function down(): void
    {
        Schema::dropIfExists('tuition_entries');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('tuition_reminded_at'));
    }
};
