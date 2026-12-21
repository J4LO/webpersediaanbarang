<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('barang_masuks', function (Blueprint $table): void {
            $table->text('keterangan')->nullable()->after('bukti_masuk_path');
            $table->text('cancel_reason')->nullable()->after('reversed_by');
            $table->timestamp('edited_at')->nullable()->after('cancel_reason');
            $table->foreignId('edited_by')->nullable()->after('edited_at')->constrained('users')->restrictOnDelete();
        });

        Schema::table('barang_keluars', function (Blueprint $table): void {
            $table->string('recipient_name', 120)->nullable()->after('tanggal_keluar');
            $table->text('keterangan')->nullable()->after('bukti_keluar_path');
            $table->text('cancel_reason')->nullable()->after('reversed_by');
            $table->text('correction_reason')->nullable()->after('cancel_reason');
            $table->foreignId('replaced_by_id')->nullable()->after('correction_reason')->constrained('barang_keluars')->restrictOnDelete();
            $table->foreignId('replaces_id')->nullable()->after('replaced_by_id')->constrained('barang_keluars')->restrictOnDelete();
            $table->timestamp('edited_at')->nullable()->after('replaces_id');
            $table->foreignId('edited_by')->nullable()->after('edited_at')->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('barang_keluars', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('edited_by');
            $table->dropConstrainedForeignId('replaces_id');
            $table->dropConstrainedForeignId('replaced_by_id');
            $table->dropColumn(['recipient_name', 'keterangan', 'cancel_reason', 'correction_reason', 'edited_at']);
        });

        Schema::table('barang_masuks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('edited_by');
            $table->dropColumn(['keterangan', 'cancel_reason', 'edited_at']);
        });
    }
};
