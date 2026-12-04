<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Reservasi stok per batch untuk setiap baris order
        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('order_item_id')->constrained();
            $table->foreignId('inventory_item_id')->constrained();
            $table->foreignId('batch_id')->constrained('inventory_batches');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('cost')->default(0); // HPP bagian ini (Rupiah)
            $table->string('status', 20)->default('active'); // active | consumed | released
            $table->timestamps();
            $table->index(['order_id', 'status']);
        });

        // Versi resep yang berlaku saat order dibuat (snapshot; versi resep tidak pernah dihapus)
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('recipe_version_id')->nullable()->after('product_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex(['recipe_version_id']);
            $table->dropColumn('recipe_version_id');
        });

        Schema::dropIfExists('stock_reservations');
    }
};