<?php

namespace App\Providers;

use App\Models\Facility;
use App\Models\Field;
use App\Models\FieldPhoto;
use App\Models\FieldPrice;
use App\Models\OperatingHour;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Reservation;
use App\Models\ReservationDetail;
use App\Models\Review;
use App\Models\ScheduleBlock;
use App\Models\Sport;
use App\Models\Venue;
use App\Policies\PaymentPolicy;
use App\Policies\ReservationDetailPolicy;
use App\Policies\ReservationPolicy;
use App\Policies\ReviewPolicy;
use App\Policies\SportPolicy;
use App\Policies\TenantResourcePolicy;
use App\Support\CurrentTenant;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CurrentTenant::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Venue::class, TenantResourcePolicy::class);
        Gate::policy(Field::class, TenantResourcePolicy::class);
        Gate::policy(FieldPhoto::class, TenantResourcePolicy::class);
        Gate::policy(Facility::class, TenantResourcePolicy::class);
        Gate::policy(FieldPrice::class, TenantResourcePolicy::class);
        Gate::policy(OperatingHour::class, TenantResourcePolicy::class);
        Gate::policy(ScheduleBlock::class, TenantResourcePolicy::class);
        Gate::policy(ReservationDetail::class, ReservationDetailPolicy::class);
        Gate::policy(Reservation::class, ReservationPolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(PaymentMethod::class, TenantResourcePolicy::class);
        Gate::policy(Review::class, ReviewPolicy::class);
        Gate::policy(Sport::class, SportPolicy::class);
    }
}
