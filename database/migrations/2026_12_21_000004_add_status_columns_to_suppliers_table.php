<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true)->after('phone');
            $table->timestamp('deactivated_at')->nullable()->after('is_active');
            $table->foreignId('deactivated_by')->nullable()->after('deactivated_at')->constrained('users')->restrictOnDelete();
            $table->text('deactivation_reason')->nullable()->after('deactivated_by');
            $table->timestamp('reactivated_at')->nullable()->after('deactivation_reason');
            $table->foreignId('reactivated_by')->nullable()->after('reactivated_at')->constrained('users')->restrictOnDelete();
            $table->text('reactivation_reason')->nullable()->after('reactivated_by');

            $table->index('is_active', 'suppliers_is_active_idx');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table): void {
            $table->dropIndex('suppliers_is_active_idx');
            $table->dropConstrainedForeignId('reactivated_by');
            $table->dropConstrainedForeignId('deactivated_by');
            $table->dropColumn([
                'is_active',
                'deactivated_at',
                'deactivation_reason',
                'reactivated_at',
                'reactivation_reason',
            ]);
        });
    }
};
