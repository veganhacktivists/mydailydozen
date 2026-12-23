<?php

namespace App\Providers;

use App\Models\User;
use App\Observers\UserObserver;
use Illuminate\Mail\Markdown;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        User::observe(UserObserver::class);

        // Sessions signed out by a password change go to the login page instead of a blank 401
        AuthenticateSession::redirectUsing(fn () => route('login'));

        // Text people type, like contact messages, stays text in Markdown emails
        Markdown::withSecuredEncoding();

        // HTTPS ends at Cloudflare, so links would otherwise be http://. The host is
        // pinned too, so a forged Host header can't end up in a password reset email.
        if ($this->app->environment('production')) {
            URL::forceRootUrl(config('app.url'));
            URL::forceScheme('https');
        }
    }
}
