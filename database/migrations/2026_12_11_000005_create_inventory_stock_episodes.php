<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_stock_episodes', function (Blueprint $table): void {
            $table->id();
            $table->string('barang_id', 30);
            $table->foreign('barang_id')->references('id')->on('barangs')->restrictOnDelete();
            $table->string('alert_type', 20);
            $table->unsignedBigInteger('opening_quantity');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->index(['barang_id', 'closed_at']);
            $table->index(['delivered_at', 'id']);
        });

        // Adopt opening conditions at cutover without announcing a new stock transition.
        $balances = DB::table('barang_masuks')
            ->whereNull('reversed_at')->groupBy('barang_id')
            ->selectRaw('barang_id, SUM(remaining_quantity) AS balance')
            ->havingRaw('COUNT(*) = COUNT(remaining_quantity)');
        $items = DB::table('barangs')->joinSub($balances, 'stock', 'barangs.id', '=', 'stock.barang_id')
            ->whereColumn('stock.balance', '<=', 'barangs.minimum_stock')
            ->select(['barangs.id', 'stock.balance'])->orderBy('barangs.id')->get();
        foreach ($items as $item) {
            DB::table('inventory_stock_episodes')->insert([
                'barang_id' => $item->id, 'alert_type' => (int) $item->balance === 0 ? 'out_of_stock' : 'low_stock',
                'opening_quantity' => $item->balance, 'opened_at' => now(), 'delivered_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_stock_episodes');
    }
};
