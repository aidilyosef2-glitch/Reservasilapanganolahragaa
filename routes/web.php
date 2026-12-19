<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CustomerFieldController;
use App\Http\Controllers\CustomerPaymentController;
use App\Http\Controllers\CustomerReservationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TenantDashboardController;
use App\Http\Controllers\TenantFacilityController;
use App\Http\Controllers\TenantFieldController;
use App\Http\Controllers\TenantManagementController;
use App\Http\Controllers\TenantModuleController;
use App\Http\Controllers\TenantPaymentController;
use App\Http\Controllers\TenantProfileController;
use App\Http\Controllers\TenantReportController;
use App\Http\Controllers\TenantReservationController;
use App\Http\Controllers\TenantScheduleController;
use App\Http\Controllers\TenantSportController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:5,1');

    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:5,1')
        ->name('password.update');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('/profile', [ProfileController::class, 'edit'])->middleware('active')->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->middleware('active')->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('active')->name('profile.password');
});

Route::middleware(['auth', 'active', 'verified'])
    ->prefix('notifications')
    ->name('notifications.')
    ->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::patch('/read-all', [NotificationController::class, 'readAll'])->name('read-all');
        Route::patch('/{notification}/read', [NotificationController::class, 'read'])->name('read');
        Route::get('/{notification}/open', [NotificationController::class, 'open'])->name('open');
    });

Route::middleware(['auth', 'active', 'verified', 'role:super-admin', 'permission:system.activity.view'])
    ->prefix('super-admin')
    ->name('super-admin.')
    ->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'superAdmin'])->name('dashboard');
        Route::get('/tenants', [DashboardController::class, 'superAdmin'])->name('tenants.index');
        Route::get('/tenants/{tenant}', [DashboardController::class, 'tenantDetails'])
            ->middleware('permission:tenant.view.all')
            ->name('tenants.show');
        Route::get('/activity', [DashboardController::class, 'activity'])->name('activity');
        Route::get('/modules/{module}', [DashboardController::class, 'placeholder'])
            ->whereIn('module', ['users', 'fields', 'reservations', 'payments', 'reports', 'settings'])
            ->name('modules.show');
        Route::post('/tenants', [TenantManagementController::class, 'store'])
            ->middleware('permission:tenant.manage_admins')
            ->name('tenants.store');
        Route::put('/tenants/{tenant}', [TenantManagementController::class, 'update'])
            ->middleware('permission:tenant.manage_admins')
            ->name('tenants.update');
        Route::patch('/tenants/{tenant}/status', [TenantManagementController::class, 'updateStatus'])
            ->middleware('permission:tenant.manage_admins')
            ->name('tenants.status');
        Route::post('/tenants/{tenant}/admins', [TenantManagementController::class, 'storeAdmin'])
            ->middleware('permission:tenant.manage_admins')
            ->name('tenants.admins.store');
        Route::put('/tenants/{tenant}/admins/{user}', [TenantManagementController::class, 'updateAdmin'])
            ->middleware('permission:tenant.manage_admins')
            ->name('tenants.admins.update');
        Route::patch('/tenants/{tenant}/admins/{user}/status', [TenantManagementController::class, 'updateAdminStatus'])
            ->middleware('permission:tenant.manage_admins')
            ->name('tenants.admins.status');
    });

Route::middleware([
    'auth',
    'active',
    'verified',
    'role:tenant-admin',
    'permission:tenant.dashboard.view',
    'permission:tenant.data.view',
    'tenant.context',
])
    ->prefix('tenant')
    ->name('tenant.')
    ->group(function () {
        Route::get('/dashboard', [TenantDashboardController::class, 'index'])->name('dashboard');
        Route::get('/profile', [TenantProfileController::class, 'edit'])
            ->middleware('permission:profile.update')
            ->name('profile.edit');
        Route::put('/profile', [TenantProfileController::class, 'update'])
            ->middleware('permission:profile.update')
            ->name('profile.update');
        Route::get('/modules/{module}', [TenantModuleController::class, 'show'])
            ->whereIn('module', ['fields', 'prices', 'reservations', 'customers', 'payments', 'reports'])
            ->name('modules.show');
        Route::get('/schedule', [TenantScheduleController::class, 'index'])->name('schedule.index');
        Route::put('/fields/{field}/operating-hours', [TenantScheduleController::class, 'updateHours'])
            ->whereNumber('field')
            ->name('schedule.hours.update');
        Route::post('/schedule/blocks', [TenantScheduleController::class, 'storeBlock'])->name('schedule.blocks.store');
        Route::put('/schedule/blocks/{block}', [TenantScheduleController::class, 'updateBlock'])
            ->whereNumber('block')
            ->name('schedule.blocks.update');
        Route::delete('/schedule/blocks/{block}', [TenantScheduleController::class, 'destroyBlock'])
            ->whereNumber('block')
            ->name('schedule.blocks.destroy');
        Route::get('/fields', [TenantFieldController::class, 'index'])->name('fields.index');
        Route::get('/fields/create', [TenantFieldController::class, 'create'])->name('fields.create');
        Route::post('/fields', [TenantFieldController::class, 'store'])->name('fields.store');
        Route::get('/fields/{field}/edit', [TenantFieldController::class, 'edit'])->whereNumber('field')->name('fields.edit');
        Route::get('/fields/{field}', [TenantFieldController::class, 'show'])->whereNumber('field')->name('fields.show');
        Route::get('/fields/{field}/availability', [TenantScheduleController::class, 'checkAvailability'])
            ->whereNumber('field')
            ->name('fields.availability');
        Route::put('/fields/{field}', [TenantFieldController::class, 'update'])->whereNumber('field')->name('fields.update');
        Route::patch('/fields/{field}/status', [TenantFieldController::class, 'updateStatus'])->whereNumber('field')->name('fields.status');
        Route::delete('/fields/{field}', [TenantFieldController::class, 'destroy'])->whereNumber('field')->name('fields.destroy');
        Route::delete('/fields/{field}/photos/{photo}', [TenantFieldController::class, 'destroyPhoto'])
            ->whereNumber('field')
            ->whereNumber('photo')
            ->name('fields.photos.destroy');
        Route::get('/sports', [TenantSportController::class, 'index'])->name('sports.index');
        Route::post('/sports', [TenantSportController::class, 'store'])->name('sports.store');
        Route::put('/sports/{sport}', [TenantSportController::class, 'update'])->whereNumber('sport')->name('sports.update');
        Route::patch('/sports/{sport}/status', [TenantSportController::class, 'updateStatus'])
            ->whereNumber('sport')
            ->name('sports.status');
        Route::get('/facilities', [TenantFacilityController::class, 'index'])->name('facilities.index');
        Route::post('/facilities', [TenantFacilityController::class, 'store'])->name('facilities.store');
        Route::put('/facilities/{facility}', [TenantFacilityController::class, 'update'])
            ->whereNumber('facility')
            ->name('facilities.update');
        Route::patch('/facilities/{facility}/status', [TenantFacilityController::class, 'updateStatus'])
            ->whereNumber('facility')
            ->name('facilities.status');
        Route::get('/reservations', [TenantReservationController::class, 'index'])->name('reservations.index');
        Route::get('/reservations/{reservation}', [TenantDashboardController::class, 'showReservation'])
            ->whereNumber('reservation')
            ->name('reservations.show');
        Route::get('/payments', [TenantPaymentController::class, 'index'])->name('payments.index');
        Route::get('/reports', [TenantReportController::class, 'index'])->name('reports.index');
        Route::get('/payments/{payment}', [TenantPaymentController::class, 'show'])
            ->whereNumber('payment')
            ->name('payments.show');
        Route::post('/payments/{payment}/verify', [TenantPaymentController::class, 'verify'])
            ->middleware('throttle:10,1')
            ->whereNumber('payment')
            ->name('payments.verify');
        Route::post('/payments/{payment}/reject', [TenantPaymentController::class, 'reject'])
            ->middleware('throttle:10,1')
            ->whereNumber('payment')
            ->name('payments.reject');
        Route::get('/payments/{payment}/proof', [TenantPaymentController::class, 'proof'])
            ->whereNumber('payment')
            ->name('payments.proof');
        Route::get('/payment-methods', [TenantPaymentController::class, 'methods'])->name('payments.methods');
        Route::post('/payment-methods', [TenantPaymentController::class, 'storeMethod'])->name('payments.methods.store');
        Route::put('/payment-methods/{method}', [TenantPaymentController::class, 'updateMethod'])
            ->whereNumber('method')
            ->name('payments.methods.update');
        Route::get('/payment-methods/{method}/qris', [TenantPaymentController::class, 'qris'])
            ->whereNumber('method')
            ->name('payments.methods.qris');
        Route::get('/tenants/{tenant}', [DashboardController::class, 'tenantDetails'])
            ->middleware('tenant.resource')
            ->name('tenants.show');
    });

Route::middleware(['auth', 'active', 'verified', 'role:customer', 'permission:customer.dashboard.view'])
    ->prefix('customer')
    ->name('customer.')
    ->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'customer'])->name('dashboard');
        Route::get('/fields', [CustomerFieldController::class, 'index'])->name('fields.index');
        Route::get('/fields/{field}/availability', [CustomerFieldController::class, 'availability'])
            ->whereNumber('field')
            ->name('fields.availability');
        Route::get('/fields/{field}/quote', [CustomerFieldController::class, 'quote'])
            ->whereNumber('field')
            ->name('fields.quote');
        Route::post('/fields/{field}/reservations', [CustomerFieldController::class, 'store'])
            ->middleware('throttle:10,1')
            ->whereNumber('field')
            ->name('fields.reservations.store');
        Route::get('/fields/{field}', [CustomerFieldController::class, 'show'])
            ->whereNumber('field')
            ->name('fields.show');
        Route::get('/reservations', [CustomerReservationController::class, 'index'])->name('reservations.index');
        Route::get('/reservations/{reservation}', [CustomerReservationController::class, 'show'])
            ->whereNumber('reservation')
            ->name('reservations.show');
        Route::get('/reservations/{reservation}/payment', [CustomerPaymentController::class, 'invoice'])
            ->whereNumber('reservation')
            ->name('payments.invoice');
        Route::post('/reservations/{reservation}/payment', [CustomerPaymentController::class, 'submit'])
            ->middleware('throttle:10,1')
            ->whereNumber('reservation')
            ->name('payments.submit');
        Route::get('/payments', [CustomerPaymentController::class, 'index'])->name('payments.index');
        Route::get('/payments/{payment}', [CustomerPaymentController::class, 'show'])
            ->whereNumber('payment')
            ->name('payments.show');
        Route::get('/payments/{payment}/proof', [CustomerPaymentController::class, 'proof'])
            ->whereNumber('payment')
            ->name('payments.proof');
        Route::get('/payment-methods/{paymentMethod}/qris', [CustomerPaymentController::class, 'qris'])
            ->whereNumber('paymentMethod')
            ->name('payments.methods.qris');
        Route::patch('/reservations/{reservation}/cancel', [CustomerReservationController::class, 'cancel'])
            ->whereNumber('reservation')
            ->name('reservations.cancel');
    });
