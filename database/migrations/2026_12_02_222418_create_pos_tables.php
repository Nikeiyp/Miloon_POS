<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('admin')->after('password');  // owner | admin
            $table->string('status', 20)->default('active')->after('role');   // active | inactive
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained();
            $table->string('sku', 40)->nullable()->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->unsignedInteger('base_price');                    // Rupiah, integer
            $table->string('status', 20)->default('active');          // active | inactive | unavailable
            $table->timestamps();
            $table->index(['category_id', 'status']);
        });

        // Topping/modifier dipakai bersama banyak produk -> tabel global + pivot
        Schema::create('modifiers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('price_delta')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('modifier_product', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('modifier_id')->constrained()->cascadeOnDelete();
            $table->primary(['product_id', 'modifier_id']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('whatsapp', 20)->unique();                 // sudah dinormalisasi: 628xxxx
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('hold_orders', function (Blueprint $table) {
            $table->id();
            $table->string('hold_number', 30)->unique();
            $table->foreignId('created_by')->constrained('users');
            $table->string('order_type', 30)->default('dine_in');
            $table->foreignId('customer_id')->nullable()->constrained();
            $table->string('note')->nullable();
            $table->json('cart');
            $table->string('status', 20)->default('open');            // open | converted | discarded | expired
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 30)->unique();             // MLN-20261202-0001
            $table->foreignId('customer_id')->nullable()->constrained();
            $table->string('customer_name')->nullable();              // snapshot
            $table->string('customer_whatsapp', 20)->nullable();      // snapshot
            $table->string('order_type', 30);                         // dine_in | takeaway | whatsapp_pickup | internal_delivery | gojek
            $table->string('order_status', 30)->default('confirmed');
            $table->string('payment_status', 30)->default('unpaid');  // unpaid | pending | partially_paid | paid
            $table->string('note')->nullable();
            $table->unsignedInteger('subtotal');
            $table->unsignedInteger('discount_total')->default(0);
            $table->unsignedInteger('total');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['order_status', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->string('product_name');                           // snapshot
            $table->unsignedInteger('unit_price');                    // snapshot
            $table->unsignedSmallInteger('quantity');
            $table->json('modifiers')->nullable();                    // snapshot: [{name, price_delta}]
            $table->string('note')->nullable();
            $table->unsignedInteger('line_total');
            $table->unsignedInteger('hpp_snapshot')->default(0);      // diisi di Step 8
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->string('method', 20);                             // cash | qris
            $table->unsignedInteger('amount');
            $table->string('status', 20)->default('pending');         // pending | paid | failed
            $table->unsignedInteger('cash_received')->nullable();
            $table->unsignedInteger('change_amount')->nullable();
            $table->string('reference')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        // Registry idempotency: request yang sama tidak boleh membuat order ganda
        Schema::create('transaction_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->foreignId('actor_id')->constrained('users');
            $table->foreignId('hold_order_id')->nullable()->constrained();
            $table->string('payload_hash', 64);
            $table->string('status', 30)->default('processing');      // processing | succeeded | failed
            $table->foreignId('order_id')->nullable()->constrained();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('action', 60);
            $table->string('entity_type', 60)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('transaction_requests');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('hold_orders');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('modifier_product');
        Schema::dropIfExists('modifiers');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'status']);
        });
    }
};