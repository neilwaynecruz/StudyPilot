<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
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

        $this->configureRateLimiters();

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

    /**
     * Register isolated named rate-limit buckets so high-frequency endpoints (live sync,
     * flashcard reviews) never share counters with lower-limit auth or write routes.
     */
    private function configureRateLimiters(): void
    {
        RateLimiter::for('auth-login', function (Request $request): array {
            $ip = (string) $request->ip();
            $email = $request->input('email');
            $account = is_string($email) ? hash('sha256', strtolower(trim($email))) : null;

            return array_values(array_filter([
                Limit::perMinute(10)->by($ip),
                $account ? Limit::perMinute(10)->by("email:{$account}|{$ip}") : null,
                $account ? Limit::perMinute(10)->by("account:{$account}") : null,
            ]));
        });

        $publicIpLimits = [
            'auth-register' => 10,
            'auth-2fa-challenge' => 10,
            'auth-forgot-password' => 5,
            'auth-reset-password' => 5,
            'auth-email-verify' => 15,
            'demo-start' => 8,
        ];

        foreach ($publicIpLimits as $name => $perMinute) {
            RateLimiter::for($name, function (Request $request) use ($name, $perMinute): array {
                $limits = [Limit::perMinute($perMinute)->by((string) $request->ip())];
                $identifier = match ($name) {
                    'auth-2fa-challenge' => $request->input('challenge_token'),
                    'auth-forgot-password', 'auth-reset-password' => $request->input('email'),
                    default => null,
                };
                if (is_string($identifier) && $identifier !== '') {
                    $key = $name === 'auth-2fa-challenge' ? $identifier : strtolower(trim($identifier));
                    $limits[] = Limit::perMinute($perMinute)->by('target:'.hash('sha256', $key));
                }

                return $limits;
            });
        }

        $userLimits = [
            'sync-state' => 180,
            'review-submit' => 180,
            'review-session' => 60,
            'achievements-check' => 40,
            'planner-preview' => 60,
            'planner-write' => 30,
            'profile-avatar' => 20,
            'profile-security' => 10,
            'account-sessions' => 30,
            'email-verify-resend' => 3,
            'two-factor-setup' => 10,
            'two-factor-confirm' => 10,
            'two-factor-recovery' => 5,
            'two-factor-disable' => 5,
            'account-export' => 10,
            'account-delete' => 5,
        ];

        foreach ($userLimits as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request): Limit => Limit::perMinute($perMinute)->by(
                $request->user() ? 'u:'.$request->user()->getAuthIdentifier() : 'ip:'.$request->ip()
            ));
        }
    }
}
