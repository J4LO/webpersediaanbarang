<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('barangs', function (Blueprint $table): void {
            $table->unsignedInteger('minimum_stock')->default(5);
        });
    }

    public function down(): void
    {
        Schema::table('barangs', function (Blueprint $table): void {
            $table->dropColumn('minimum_stock');
        });
    }
};
