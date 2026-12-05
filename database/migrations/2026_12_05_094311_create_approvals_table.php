<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Antrean persetujuan Owner. Dibuat generik: dipakai lagi untuk refund dan stock opname.
        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);                          // order_cancellation | refund | stock_opname
            $table->string('subject_type', 40);                  // mis. Order
            $table->unsignedBigInteger('subject_id');
            $table->string('status', 20)->default('pending');    // pending | approved | rejected
            $table->foreignId('requested_by')->constrained('users');
            $table->text('reason');
            $table->json('payload')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->string('decision_note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['type', 'status']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approvals');
    }
};