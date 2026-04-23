<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('barang_masuks', function (Blueprint $table): void {
            $table->foreign('barang_id', 'barang_masuks_barang_id_foreign')
                ->references('id')
                ->on('barangs')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('supplier_id', 'barang_masuks_supplier_id_foreign')
                ->references('id')
                ->on('suppliers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('barang_keluars', function (Blueprint $table): void {
            $table->foreign('barang_id', 'barang_keluars_barang_id_foreign')
                ->references('id')
                ->on('barangs')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('barang_masuks', function (Blueprint $table): void {
            $table->dropForeign('barang_masuks_barang_id_foreign');
            $table->dropForeign('barang_masuks_supplier_id_foreign');
        });

        Schema::table('barang_keluars', function (Blueprint $table): void {
            $table->dropForeign('barang_keluars_barang_id_foreign');
        });
    }
};

