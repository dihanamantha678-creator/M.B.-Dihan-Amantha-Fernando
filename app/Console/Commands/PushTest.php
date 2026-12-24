<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Sends one harmless test notification to a person's devices (FR-30), with no email, SMS or
 * alert, and prints what each push service answered. For checking push works, and for demos.
 *
 *   PowerShell:  $env:OPENSSL_CONF = "config/openssl.cnf"; php artisan dmeas:push-test you@gmail.com
 */
class PushTest extends Command
{
    protected $signature = 'dmeas:push-test {email : The account whose devices get the test}';

    protected $description = 'Send a test browser push to one person\'s devices';

    public function handle(WebPushChannel $channel): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No account has that email address.');

            return self::FAILURE;
        }
        if ($user->pushSubscriptions()->doesntExist()) {
            $this->warn("{$user->name} has not turned on alerts on any device. Open the Alerts page in Chrome and press Turn on.");

            return self::FAILURE;
        }
        if (PHP_OS_FAMILY === 'Windows' && ! getenv('OPENSSL_CONF')) {
            $this->warn('On Windows, run this first:  $env:OPENSSL_CONF = "config/openssl.cnf"');

            return self::FAILURE;
        }

        $test = new class extends Notification
        {
            public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
            {
                return (new WebPushMessage)
                    ->title('DMEAS test')
                    ->body('Browser push works on this device. Real alerts will look like this.')
                    ->icon('/icons/dmeas-192.png')
                    ->tag('dmeas-test')
                    ->data(['url' => route('alerts.index')])
                    ->options(['TTL' => 600]);
            }
        };

        $failed = 0;
        foreach ($channel->send($user, $test) as $report) {
            $host = parse_url($report->getEndpoint(), PHP_URL_HOST);
            $status = $report->getResponse()?->getStatusCode() ?? 'no answer';

            if ($report->isSuccess()) {
                $this->info("Sent to a device at {$host} ({$status}).");
            } else {
                $failed++;
                $this->error("Failed at {$host} ({$status}).".($report->isSubscriptionExpired() ? ' That device was removed.' : ''));
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
