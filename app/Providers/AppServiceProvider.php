<?php

namespace App\Providers;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Every web page now goes through SecurityHeaders.
        Route::pushMiddlewareToGroup('web', SecurityHeaders::class);
    }
}