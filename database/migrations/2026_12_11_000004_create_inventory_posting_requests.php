<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_posting_requests', function (Blueprint $table): void {
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('operation', 12);
            $table->uuid('request_key');
            $table->char('fingerprint', 64);
            $table->foreignId('receipt_id')->nullable()->constrained('barang_masuks')->restrictOnDelete();
            $table->foreignId('issue_id')->nullable()->constrained('barang_keluars')->restrictOnDelete();
            $table->primary(['actor_id', 'operation', 'request_key'], 'inventory_request_identity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_posting_requests');
    }
};
