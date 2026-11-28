<?php

namespace App\Providers;

use App\Services\EmailNotifikasi;
use App\Services\Notifikasi;
use Carbon\Carbon;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // DIP (§10 SPEC): injeksikan implementasi EmailNotifikasi untuk abstraksi Notifikasi
        $this->app->bind(Notifikasi::class, EmailNotifikasi::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Carbon::setLocale('id');
    }
}
