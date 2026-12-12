<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('barang_masuks', function (Blueprint $table): void {
            // Null explicitly means historical stock has not been reconciled.
            $table->unsignedInteger('remaining_quantity')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->index(['barang_id', 'tanggal_masuk', 'id'], 'incoming_fifo_order');
        });
        Schema::table('barang_keluars', function (Blueprint $table): void {
            $table->timestamp('fifo_processed_at')->nullable();
            $table->decimal('original_hpp', 15, 2)->nullable();
            $table->decimal('original_total_hpp', 15, 2)->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->index(['barang_id', 'tanggal_keluar', 'id'], 'outgoing_fifo_order');
        });
        Schema::create('barang_keluar_alokasis', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('barang_keluar_id')->constrained('barang_keluars')->restrictOnDelete();
            $table->foreignId('barang_masuk_id')->constrained('barang_masuks')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 15, 2);
            $table->decimal('total_cost', 15, 2);
            $table->string('origin', 20)->default('recorded');
            $table->timestamps();
            $table->unique(['barang_keluar_id', 'barang_masuk_id'], 'fifo_allocation_unique');
        });
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                $suffix = strtolower($event);
                DB::unprepared("CREATE TRIGGER fifo_remaining_{$suffix} BEFORE {$event} ON barang_masuks WHEN NEW.remaining_quantity IS NOT NULL AND (NEW.remaining_quantity < 0 OR NEW.remaining_quantity > NEW.jumlah_barang) BEGIN SELECT RAISE(ABORT, 'Invalid batch remainder'); END");
                DB::unprepared("CREATE TRIGGER fifo_allocation_{$suffix} BEFORE {$event} ON barang_keluar_alokasis WHEN NEW.quantity <= 0 OR NEW.unit_cost < 0 OR NEW.total_cost < 0 BEGIN SELECT RAISE(ABORT, 'Invalid FIFO allocation'); END");
            }
        } else {
            DB::statement('ALTER TABLE barang_masuks ADD CONSTRAINT fifo_remaining_bounds CHECK (remaining_quantity IS NULL OR (remaining_quantity >= 0 AND remaining_quantity <= jumlah_barang))');
            DB::statement('ALTER TABLE barang_keluar_alokasis ADD CONSTRAINT fifo_allocation_bounds CHECK (quantity > 0 AND unit_cost >= 0 AND total_cost >= 0)');
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            foreach (['insert', 'update'] as $event) {
                DB::statement('DROP TRIGGER IF EXISTS fifo_remaining_'.$event);
                DB::statement('DROP TRIGGER IF EXISTS fifo_allocation_'.$event);
            }
        } else {
            $mysql = Schema::getConnection();
            $clause = $driver === 'mysql' && ! $mysql->isMaria() ? 'DROP CHECK' : 'DROP CONSTRAINT';
            DB::statement('ALTER TABLE barang_masuks '.$clause.' fifo_remaining_bounds');
        }
        Schema::dropIfExists('barang_keluar_alokasis');
        Schema::table('barang_keluars', function (Blueprint $table): void {
            $table->dropForeign(['reversed_by']);
            $table->dropIndex('outgoing_fifo_order');
            $table->dropColumn(['fifo_processed_at', 'original_hpp', 'original_total_hpp', 'reversed_at', 'reversed_by']);
        });
        Schema::table('barang_masuks', function (Blueprint $table): void {
            $table->dropForeign(['reversed_by']);
            $table->dropIndex('incoming_fifo_order');
            $table->dropColumn(['remaining_quantity', 'reversed_at', 'reversed_by']);
        });
    }
};
