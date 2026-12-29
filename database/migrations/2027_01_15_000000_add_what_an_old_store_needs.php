<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The further categories a product is listed under, besides its main one.
        Schema::table('products', fn (Blueprint $table) => $table->json('also')->nullable());

        // A choice may be a file rather than, or as well as, something sent.
        Schema::table('product_variants', function (Blueprint $table) {
            $table->foreignId('file_id')->nullable()->constrained('media')->nullOnDelete();
            $table->boolean('digital')->default(false);
        });

        // An order brought from another shop keeps the number its buyer knows.
        Schema::table('orders', fn (Blueprint $table) => $table->string('old_number', 20)->nullable()->unique());
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['old_number']);
            $table->dropColumn('old_number');
        });
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('file_id');
            $table->dropColumn('digital');
        });
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('also'));
    }
};
