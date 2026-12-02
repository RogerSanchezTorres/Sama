<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Identificador de la cuarta categoría (tabla sub_sub_subcategories).
            // Se deja nullable para no alterar los productos ya existentes.
            $table->unsignedBigInteger('sub_sub_subcategory_id')
                ->nullable()
                ->after('subsubcategory_id');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('sub_sub_subcategory_id');
        });
    }
};
