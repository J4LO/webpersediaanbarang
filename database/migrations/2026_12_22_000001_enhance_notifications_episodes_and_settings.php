<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventory_settings')) {
            Schema::create('inventory_settings', function (Blueprint $table): void {
                $table->string('key', 100)->primary();
                $table->text('value')->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });

            DB::table('inventory_settings')->insert([
                [
                    'key' => 'aging_stock_enabled',
                    'value' => config('inventory.aging_enabled', true) ? '1' : '0',
                    'updated_by' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'key' => 'aging_stock_days',
                    'value' => (string) max(1, min(3650, (int) config('inventory.aging_days', 90))),
                    'updated_by' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }

        if (Schema::hasTable('inventory_stock_episodes')) {
            Schema::table('inventory_stock_episodes', function (Blueprint $table): void {
                if (! Schema::hasColumn('inventory_stock_episodes', 'barang_masuk_id')) {
                    $table->foreignId('barang_masuk_id')
                        ->nullable()
                        ->after('barang_id')
                        ->constrained('barang_masuks')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('inventory_stock_episodes', 'threshold_days')) {
                    $table->unsignedInteger('threshold_days')->nullable()->after('opening_quantity');
                }

                if (! Schema::hasColumn('inventory_stock_episodes', 'age_days')) {
                    $table->unsignedInteger('age_days')->nullable()->after('threshold_days');
                }

                $table->index(['alert_type', 'barang_masuk_id', 'closed_at'], 'ise_alert_batch_closed_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('inventory_stock_episodes')) {
            Schema::table('inventory_stock_episodes', function (Blueprint $table): void {
                if (Schema::hasColumn('inventory_stock_episodes', 'barang_masuk_id')) {
                    $table->dropIndex('ise_alert_batch_closed_idx');
                    $table->dropForeign(['barang_masuk_id']);
                    $table->dropColumn('barang_masuk_id');
                }

                foreach (['threshold_days', 'age_days'] as $col) {
                    if (Schema::hasColumn('inventory_stock_episodes', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('inventory_settings');
    }
};
