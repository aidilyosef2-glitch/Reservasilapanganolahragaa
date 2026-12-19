<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sports', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::table('fields', function (Blueprint $table) {
            $table->string('surface_type', 100)->nullable();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->string('dimensions', 100)->nullable();
            $table->softDeletes();
        });

        DB::table('fields')->where('status', 'active')->update(['status' => 'available']);

        Schema::table('fields', function (Blueprint $table) {
            $table->string('status')->default('available')->change();
        });

        Schema::create('facilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'name']);
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::create('facility_field', function (Blueprint $table) {
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('field_id');
            $table->unsignedBigInteger('facility_id');
            $table->timestamps();
            $table->primary(['tenant_id', 'field_id', 'facility_id']);
            $table->foreign(['tenant_id', 'field_id'])
                ->references(['tenant_id', 'id'])
                ->on('fields')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'facility_id'])
                ->references(['tenant_id', 'id'])
                ->on('facilities')
                ->restrictOnDelete();
        });

        Schema::create('field_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('field_id');
            $table->string('path')->unique();
            $table->string('alt_text', 150)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'field_id', 'sort_order']);
            $table->foreign(['tenant_id', 'field_id'])
                ->references(['tenant_id', 'id'])
                ->on('fields')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_photos');
        Schema::dropIfExists('facility_field');
        Schema::dropIfExists('facilities');

        DB::table('fields')->where('status', 'available')->update(['status' => 'active']);
        Schema::table('fields', function (Blueprint $table) {
            $table->string('status')->default('active')->change();
            $table->dropSoftDeletes();
            $table->dropColumn(['surface_type', 'capacity', 'dimensions']);
        });

        Schema::table('sports', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'is_active']);
            $table->dropForeign(['tenant_id']);
            $table->dropColumn('tenant_id');
        });
    }
};
