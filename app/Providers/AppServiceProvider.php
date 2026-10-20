<?php

namespace App\Providers;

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
        \Illuminate\Pagination\Paginator::useTailwind();
        \Illuminate\Support\Facades\View::composer('layouts.app', function ($view) {
            $view->with('brand', \App\Models\Setting::current());
        });
        \Illuminate\Support\Carbon::setLocale('de');
    }
}
