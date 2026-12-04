<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bahan baku, kemasan, dan barang jadi. Semua jumlah = bilangan bulat dalam satuan dasar.
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('category', 30)->default('raw_material'); // raw_material | packaging | finished_good
            $table->string('base_unit', 10);                         // pcs | g | ml
            $table->unsignedInteger('min_stock')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Satu penerimaan barang = satu batch (dasar FIFO)
        Schema::create('inventory_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_code', 30)->unique();
            $table->foreignId('inventory_item_id')->constrained();
            $table->timestamp('received_at');
            $table->unsignedInteger('accepted_qty');
            $table->unsignedInteger('reserve_qty')->default(0); // di gudang (RESERVE)
            $table->unsignedInteger('active_qty')->default(0);  // di area kerja (ACTIVE)
            $table->unsignedInteger('held_qty')->default(0);    // bagian ACTIVE yang ditahan reservasi order
            $table->unsignedBigInteger('cost_total');           // nilai seluruh batch (Rupiah)
            $table->string('status', 20)->default('usable');    // usable | quarantined | damaged
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['inventory_item_id', 'status', 'received_at']);
        });

        // Ledger pergerakan stok: hanya ditambah, tidak pernah diubah
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_item_id')->constrained();
            $table->foreignId('batch_id')->constrained('inventory_batches');
            $table->string('type', 20);                       // receipt | transfer | consume | adjustment
            $table->string('from_location', 10)->nullable();  // RESERVE | ACTIVE
            $table->string('to_location', 10)->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('value')->default(0);  // nilai Rupiah berdasarkan biaya batch
            $table->string('source_type', 30)->nullable();    // receipt | order_item | manual
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['inventory_item_id', 'created_at']);
        });

        // Resep berversi. Hanya satu versi per produk yang is_current.
        Schema::create('recipe_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->unsignedSmallInteger('version_no');
            $table->boolean('is_current')->default(false);
            $table->foreignId('verified_by')->constrained('users');
            $table->timestamp('verified_at');
            $table->timestamps();
            $table->unique(['product_id', 'version_no']);
        });

        Schema::create('recipe_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipe_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained();
            $table->unsignedInteger('quantity'); // per 1 porsi produk
            $table->timestamps();
            $table->unique(['recipe_version_id', 'inventory_item_id']);
        });

        // Topping bisa ikut memakai bahan (mis. Oreo, saus)
        Schema::create('modifier_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modifier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained();
            $table->unsignedInteger('quantity'); // per 1 porsi yang memakai topping ini
            $table->timestamps();
            $table->unique(['modifier_id', 'inventory_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modifier_components');
        Schema::dropIfExists('recipe_components');
        Schema::dropIfExists('recipe_versions');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('inventory_batches');
        Schema::dropIfExists('inventory_items');
    }
};