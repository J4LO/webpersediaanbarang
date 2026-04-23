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
        Schema::create('barang_masuks', function (Blueprint $table): void {
            $table->id();
            $table->string('kode_barang_masuk', 30)->unique();
            $table->string('barang_id', 30);
            $table->foreignId('pengguna_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('supplier_id', 30);
            $table->string('supplier_name', 120);
            $table->unsignedInteger('jumlah_barang');
            $table->date('tanggal_masuk');
            $table->decimal('harga_beli', 15, 2);
            $table->decimal('total_harga', 15, 2);
            $table->decimal('hpp', 15, 2);
            $table->string('bukti_masuk_path')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('barang_masuks');
    }
};
