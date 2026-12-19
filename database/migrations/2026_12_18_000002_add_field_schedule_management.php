<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operating_hours', function (Blueprint $table) {
            $table->dropUnique('operating_hours_tenant_id_field_id_day_of_week_unique');
            $table->index(
                ['tenant_id', 'field_id', 'day_of_week'],
                'operating_hours_tenant_field_day_index',
            );
        });

        Schema::create('schedule_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->text('reason');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'type', 'starts_at', 'ends_at']);
        });

        Schema::create('schedule_block_fields', function (Blueprint $table) {
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('schedule_block_id');
            $table->unsignedBigInteger('field_id');
            $table->timestamps();
            $table->primary(['tenant_id', 'schedule_block_id', 'field_id']);
            $table->foreign(['tenant_id', 'schedule_block_id'])
                ->references(['tenant_id', 'id'])
                ->on('schedule_blocks')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'field_id'])
                ->references(['tenant_id', 'id'])
                ->on('fields')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('schedule_blocks')->exists()) {
            throw new RuntimeException(
                'Rollback ditolak karena akan menghapus data penutupan khusus atau maintenance.',
            );
        }

        $multipleIntervals = DB::table('operating_hours')
            ->select(['tenant_id', 'field_id', 'day_of_week'])
            ->groupBy(['tenant_id', 'field_id', 'day_of_week'])
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($multipleIntervals) {
            throw new RuntimeException(
                'Rollback ditolak karena jam operasional telah memiliki beberapa interval per hari.',
            );
        }

        Schema::dropIfExists('schedule_block_fields');
        Schema::dropIfExists('schedule_blocks');

        Schema::table('operating_hours', function (Blueprint $table) {
            $table->dropIndex('operating_hours_tenant_field_day_index');
            $table->unique(['tenant_id', 'field_id', 'day_of_week']);
        });
    }
};
