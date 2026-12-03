<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Penghitung nomor order per hari (dikunci saat dipakai, jadi tidak ada nomor kembar)
        Schema::create('order_sequences', function (Blueprint $table) {
            $table->date('business_date')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_sequences');
    }
};