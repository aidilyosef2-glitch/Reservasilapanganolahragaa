<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_methods', function (Blueprint $table): void {
            $table->json('details')->nullable();
            $table->string('qris_image_path')->nullable();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->string('transaction_code', 40)->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->decimal('amount_paid', 14, 2)->nullable();
            $table->json('method_snapshot')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();
        });

        DB::table('payments')->orderBy('id')->chunk(200, function ($payments): void {
            foreach ($payments as $payment) {
                $reservation = DB::table('reservations')
                    ->where('tenant_id', $payment->tenant_id)
                    ->where('id', $payment->reservation_id)
                    ->first(['customer_id']);

                DB::table('payments')
                    ->where('id', $payment->id)
                    ->update([
                        'transaction_code' => 'PAY-'.Str::upper(Str::random(24)),
                        'customer_id' => $reservation?->customer_id,
                        'amount_paid' => $payment->status === 'verified' ? $payment->amount : null,
                        'paid_at' => $payment->status === 'verified' ? $payment->verified_at : null,
                    ]);
            }
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->unique('transaction_code', 'payments_transaction_code_unique');
            $table->index(['tenant_id', 'customer_id', 'created_at'], 'payments_tenant_customer_created_index');
            $table->foreign(['tenant_id', 'customer_id'], 'payments_tenant_customer_foreign')
                ->references(['tenant_id', 'user_id'])
                ->on('customer_tenants')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        $hasPaymentWorkflowData = DB::table('payments')
            ->whereNotNull('customer_id')
            ->orWhereNotNull('amount_paid')
            ->orWhereNotNull('method_snapshot')
            ->orWhereNotNull('paid_at')
            ->orWhereNotNull('notes')
            ->orWhereNotNull('rejection_reason')
            ->exists();
        $hasPaymentMethodDetails = DB::table('payment_methods')
            ->whereNotNull('details')
            ->orWhereNotNull('qris_image_path')
            ->exists();

        if ($hasPaymentWorkflowData || $hasPaymentMethodDetails) {
            throw new RuntimeException(
                'Rollback ditolak karena akan menghapus data metode pembayaran atau riwayat transaksi.'
            );
        }

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropForeign('payments_tenant_customer_foreign');
            $table->dropIndex('payments_tenant_customer_created_index');
            $table->dropUnique('payments_transaction_code_unique');
            $table->dropColumn([
                'transaction_code',
                'customer_id',
                'amount_paid',
                'method_snapshot',
                'paid_at',
                'notes',
                'rejection_reason',
            ]);
        });

        Schema::table('payment_methods', function (Blueprint $table): void {
            $table->dropColumn(['details', 'qris_image_path']);
        });
    }
};
