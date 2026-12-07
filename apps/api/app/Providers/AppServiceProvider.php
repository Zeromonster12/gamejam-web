<?php

namespace App\Providers;

use App\Support\PrivacySessionHandler;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        Session::extend('database', function ($app) {
            $config = $app['config'];

            return new PrivacySessionHandler(
                $app['db']->connection($config->get('session.connection')),
                $config->get('session.table'),
                $config->get('session.lifetime'),
                $app,
            );
        });
    }
}
