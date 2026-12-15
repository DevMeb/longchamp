<?php

namespace App\Providers;

use App\Seo\ServiceSsr; // @ssr
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
        ServiceSsr::configurer(); // @ssr
    }
}
