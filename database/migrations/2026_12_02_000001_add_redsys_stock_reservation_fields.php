<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('stock_reserved')->default(false);
        });

        Schema::table('order_products', function (Blueprint $table) {
            $table->unsignedInteger('manual_quantity')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('order_products', function (Blueprint $table) {
            $table->dropColumn('manual_quantity');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('stock_reserved');
        });
    }
};
