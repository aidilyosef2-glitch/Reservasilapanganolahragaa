<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicateEmails = DB::table('users')
            ->selectRaw('LOWER(email) as normalized_email')
            ->groupByRaw('LOWER(email)')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicateEmails) {
            throw new RuntimeException(
                'Tenant migration dihentikan: terdapat email akun duplikat antar-tenant. Gabungkan akun pelanggan secara terkontrol terlebih dahulu.'
            );
        }

        $customerRoleId = DB::table('roles')->where('name', 'customer')->value('id');
        if ($customerRoleId) {
            $mixedRoleCustomer = DB::table('role_user as customer_pivot')
                ->join('roles as customer_role', 'customer_role.id', '=', 'customer_pivot.role_id')
                ->join('role_user as other_pivot', 'other_pivot.user_id', '=', 'customer_pivot.user_id')
                ->join('roles as other_role', 'other_role.id', '=', 'other_pivot.role_id')
                ->where('customer_role.name', 'customer')
                ->where('other_role.name', '<>', 'customer')
                ->exists();

            if ($mixedRoleCustomer) {
                throw new RuntimeException(
                    'Tenant migration dihentikan: terdapat akun pelanggan dengan role lain. Pisahkan atau rekonsiliasi akun tersebut terlebih dahulu.'
                );
            }
        }

        Schema::table('tenants', function (Blueprint $table) {
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('logo_url')->nullable();
        });

        Schema::create('customer_tenants', function (Blueprint $table) {
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['tenant_id', 'user_id']);
            $table->index(['user_id', 'tenant_id']);
        });

        if ($customerRoleId) {
            $customerUserIds = DB::table('role_user')
                ->join('users', 'users.id', '=', 'role_user.user_id')
                ->where('role_user.role_id', $customerRoleId)
                ->whereNotNull('users.tenant_id')
                ->pluck('users.id');

            $memberships = DB::table('users')
                ->join('role_user', 'role_user.user_id', '=', 'users.id')
                ->where('role_user.role_id', $customerRoleId)
                ->whereNotNull('users.tenant_id')
                ->get(['users.id as user_id', 'users.tenant_id']);

            foreach ($memberships as $membership) {
                DB::table('customer_tenants')->insert([
                    'tenant_id' => $membership->tenant_id,
                    'user_id' => $membership->user_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($customerUserIds->isNotEmpty()) {
                DB::table('role_user')
                    ->where('role_id', $customerRoleId)
                    ->whereIn('user_id', $customerUserIds)
                    ->update(['tenant_id' => null]);
                DB::table('users')->whereIn('id', $customerUserIds)->update(['tenant_id' => null]);
            }
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropUnique('users_tenant_id_email_unique');
            $table->unique('email');
            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
        });

        Schema::create('sports', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('venues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->text('address');
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('logo_url')->nullable();
            $table->text('description')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->unique(['tenant_id', 'slug']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('venue_id');
            $table->foreignId('sport_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'venue_id', 'status']);
            $table->foreign(['tenant_id', 'venue_id'])
                ->references(['tenant_id', 'id'])
                ->on('venues')
                ->restrictOnDelete();
        });

        Schema::create('field_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('field_id');
            $table->string('pricing_type', 30)->default('hourly');
            $table->unsignedTinyInteger('day_of_week')->nullable();
            $table->time('start_time');
            $table->time('end_time');
            $table->decimal('price', 14, 2);
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['tenant_id', 'field_id', 'day_of_week']);
            $table->foreign(['tenant_id', 'field_id'])
                ->references(['tenant_id', 'id'])
                ->on('fields')
                ->restrictOnDelete();
        });

        Schema::create('operating_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('field_id');
            $table->unsignedTinyInteger('day_of_week');
            $table->time('open_time');
            $table->time('close_time');
            $table->boolean('is_closed')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'field_id', 'day_of_week']);
            $table->foreign(['tenant_id', 'field_id'])
                ->references(['tenant_id', 'id'])
                ->on('fields')
                ->restrictOnDelete();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('display_name', 100);
            $table->string('method_type', 30);
            $table->text('instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'display_name']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->string('reservation_code', 40);
            $table->string('status', 30)->default('pending_payment');
            $table->dateTime('start_datetime');
            $table->dateTime('end_datetime');
            $table->dateTime('hold_expires_at')->nullable();
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'reservation_code']);
            $table->index(['tenant_id', 'status', 'start_datetime']);
            $table->index(['tenant_id', 'customer_id', 'created_at']);
            $table->foreign(['tenant_id', 'customer_id'])
                ->references(['tenant_id', 'user_id'])
                ->on('customer_tenants')
                ->restrictOnDelete();
        });

        Schema::create('reservation_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('reservation_id');
            $table->unsignedBigInteger('field_id');
            $table->dateTime('start_datetime');
            $table->dateTime('end_datetime');
            $table->decimal('unit_price', 14, 2);
            $table->decimal('subtotal', 14, 2);
            $table->timestamps();
            $table->index(['tenant_id', 'field_id', 'start_datetime', 'end_datetime']);
            $table->foreign(['tenant_id', 'reservation_id'])
                ->references(['tenant_id', 'id'])
                ->on('reservations')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'field_id'])
                ->references(['tenant_id', 'id'])
                ->on('fields')
                ->restrictOnDelete();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('reservation_id');
            $table->unsignedBigInteger('payment_method_id')->nullable();
            $table->string('payment_method', 30);
            $table->string('status', 30)->default('unpaid');
            $table->decimal('amount', 14, 2);
            $table->string('reference')->nullable();
            $table->string('proof_path')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->foreign(['tenant_id', 'reservation_id'])
                ->references(['tenant_id', 'id'])
                ->on('reservations')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'payment_method_id'])
                ->references(['tenant_id', 'id'])
                ->on('payment_methods')
                ->restrictOnDelete();
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('reservation_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->string('status', 20)->default('visible');
            $table->timestamps();
            $table->unique(['tenant_id', 'reservation_id']);
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->foreign(['tenant_id', 'reservation_id'])
                ->references(['tenant_id', 'id'])
                ->on('reservations')
                ->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id'])
                ->references(['tenant_id', 'user_id'])
                ->on('customer_tenants')
                ->restrictOnDelete();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'notifiable_type', 'notifiable_id', 'read_at'], 'notifications_tenant_recipient_index');
        });
    }

    public function down(): void
    {
        $hasHistory = DB::table('reservations')->exists()
            || DB::table('payments')->exists()
            || DB::table('reviews')->exists()
            || DB::table('notifications')->exists();

        $hasMultiTenantCustomers = DB::table('customer_tenants')
            ->select('user_id')
            ->groupBy('user_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasHistory || $hasMultiTenantCustomers) {
            throw new RuntimeException(
                'Rollback ditolak karena akan menghapus riwayat reservasi atau keanggotaan pelanggan lintas-tenant.'
            );
        }

        Schema::dropIfExists('reviews');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('reservation_details');
        Schema::dropIfExists('reservations');
        Schema::dropIfExists('operating_hours');
        Schema::dropIfExists('field_prices');
        Schema::dropIfExists('fields');
        Schema::dropIfExists('venues');
        Schema::dropIfExists('sports');

        $memberships = DB::table('customer_tenants')->get();
        foreach ($memberships as $membership) {
            DB::table('users')->where('id', $membership->user_id)->update(['tenant_id' => $membership->tenant_id]);
            DB::table('role_user')
                ->where('user_id', $membership->user_id)
                ->whereNull('tenant_id')
                ->update(['tenant_id' => $membership->tenant_id]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropUnique('users_email_unique');
            $table->unique(['tenant_id', 'email']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });

        Schema::dropIfExists('customer_tenants');

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['address', 'phone', 'logo_url']);
        });
    }
};
