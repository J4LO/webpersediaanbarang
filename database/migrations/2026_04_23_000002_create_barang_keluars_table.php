<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('barang_keluars', function (Blueprint $table): void {
            $table->id();
            $table->string('kode_barang_keluar', 30)->unique();
            $table->foreignId('pengguna_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('barang_id', 30);
            $table->unsignedInteger('jumlah_keluar');
            $table->date('tanggal_keluar');
            $table->decimal('hpp', 15, 2);
            $table->decimal('total_hpp', 15, 2);
            $table->string('bukti_keluar_path')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('barang_keluars');
    }
};
