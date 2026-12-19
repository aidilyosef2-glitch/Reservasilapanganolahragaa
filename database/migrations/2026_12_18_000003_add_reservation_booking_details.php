<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->text('customer_note')->nullable();
            $table->index(['customer_id', 'created_at'], 'reservations_customer_created_at_index');
        });

        Schema::table('reservation_details', function (Blueprint $table): void {
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->json('pricing_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        $hasReservationHistory = DB::table('reservations')
            ->whereNotNull('customer_note')
            ->exists();
        $hasPricingSnapshots = DB::table('reservation_details')
            ->whereNotNull('duration_minutes')
            ->orWhereNotNull('pricing_snapshot')
            ->exists();

        if ($hasReservationHistory || $hasPricingSnapshots) {
            throw new RuntimeException(
                'Rollback ditolak karena akan menghapus catatan pelanggan atau snapshot harga reservasi.',
            );
        }

        Schema::table('reservation_details', function (Blueprint $table): void {
            $table->dropColumn(['duration_minutes', 'pricing_snapshot']);
        });

        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropIndex('reservations_customer_created_at_index');
            $table->dropColumn('customer_note');
        });
    }
};
