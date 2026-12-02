<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Conserva la cantidad que el cliente ha añadido manualmente.
        // La columna quantity seguirá siendo la cantidad total efectiva,
        // incluyendo los complementos obligatorios.
        Schema::table('carts', function (Blueprint $table) {
            $table->unsignedInteger('manual_quantity')->default(0)->after('quantity');
        });

        // Los artículos que ya estaban en carritos se consideran añadidos
        // manualmente para no alterar las cestas existentes.
        DB::table('carts')->update([
            'manual_quantity' => DB::raw('quantity'),
        ]);

        Schema::create('product_complements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('complement_product_id')->constrained('products')->cascadeOnDelete();
            $table->string('type', 20); // required | recommended
            $table->unsignedInteger('quantity')->default(1);
            $table->timestamps();

            $table->unique(
                ['product_id', 'complement_product_id'],
                'product_complements_product_pair_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_complements');

        Schema::table('carts', function (Blueprint $table) {
            $table->dropColumn('manual_quantity');
        });
    }
};
