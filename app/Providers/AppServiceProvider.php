<?php

namespace App\Providers;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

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
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (! in_array($event->command, ['migrate:fresh', 'db:wipe'], true)) {
                return;
            }

            $connection = DB::connection($event->input->getOption('database'));
            $hosts = (array) $connection->getConfig('host');
            $loopback = $hosts !== [] && array_diff($hosts, ['127.0.0.1', '::1', 'localhost']) === [];

            if ($this->app->environment('production') || ($connection->getDriverName() !== 'sqlite' && ! $loopback)) {
                throw new RuntimeException('Table resets are restricted to local development databases. Run migrate:status to check the configured database, or use a disposable local database for a reset.');
            }
        });
    }
}
