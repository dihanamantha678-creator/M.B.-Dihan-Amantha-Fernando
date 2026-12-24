<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use App\Notifications\Channels\RetryingPushReportHandler;
use NotificationChannels\WebPush\ReportHandlerInterface;
use NotificationChannels\WebPush\WebPushChannel;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Browser push: a failure that may pass (push service down, no internet) is retried
        // by the queue, like email (NFR-10). See RetryingPushReportHandler.
        $this->app->when(WebPushChannel::class)
            ->needs(ReportHandlerInterface::class)
            ->give(RetryingPushReportHandler::class);

        // One password policy for the whole system (NFR-03):
        // at least 8 characters, with letters and numbers. Used as Password::defaults().
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // Page links (1 2 3 Next) styled with Bootstrap 5, e.g. on the admin users list.
        Paginator::useBootstrapFive();
    }
}
