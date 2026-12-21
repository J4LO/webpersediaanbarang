<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_audit_trails', function (Blueprint $table): void {
            $table->id();
            $table->string('action', 40);
            $table->string('transaction_type', 30);
            $table->unsignedBigInteger('transaction_id');
            $table->string('transaction_code', 40);
            $table->unsignedBigInteger('replacement_transaction_id')->nullable();
            $table->string('replacement_transaction_code', 40)->nullable();
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->text('reason');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->integer('stock_delta')->default(0);
            $table->decimal('value_delta', 15, 2)->default('0.00');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['transaction_type', 'transaction_id', 'id'], 'audit_tx_lookup_idx');
            $table->index(['replacement_transaction_id', 'id'], 'audit_replacement_lookup_idx');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_audit_trails');
    }
};
