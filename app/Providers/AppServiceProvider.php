<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\BlogPost;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Broadcast;
use App\Models\Cluster;
use App\Models\Equipment;
use App\Models\Expense;
use App\Models\Insurance;
use App\Models\InsuranceClaim;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PaymentProvider;
use App\Models\Pilgrim;
use App\Models\PilgrimDocument;
use App\Models\PromoCode;
use App\Models\Refund;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visa;
use App\Observers\AuditObserver;
use App\Observers\BookingObserver;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Services\LicenseClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Booking::observe(BookingObserver::class);

        // Audit trail otomatis untuk aktivitas CRUD & login.
        foreach ([
            Booking::class, Invoice::class, Payment::class, Pilgrim::class,
            PilgrimDocument::class, Visa::class, Expense::class, Lead::class,
            Refund::class, Insurance::class, InsuranceClaim::class, Equipment::class,
            Cluster::class, Package::class, Branch::class, User::class,
            PromoCode::class, Broadcast::class, PaymentProvider::class,
            Setting::class, BlogPost::class,
        ] as $model) {
            $model::observe(AuditObserver::class);
        }

        Event::listen(Login::class, function (Login $event) {
            try {
                \App\Services\AuditTrail::log('login', 'auth', $event->user?->getAuthIdentifier());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Audit login failed: ' . $e->getMessage());
            }
        });

        Event::listen(Logout::class, function (Logout $event) {
            try {
                \App\Services\AuditTrail::log('logout', 'auth', $event->user?->getAuthIdentifier());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Audit logout failed: ' . $e->getMessage());
            }
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        \Illuminate\Support\Facades\Gate::policy(\App\Models\Booking::class, \App\Policies\BookingPolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\Invoice::class, \App\Policies\InvoicePolicy::class);
    }
}
