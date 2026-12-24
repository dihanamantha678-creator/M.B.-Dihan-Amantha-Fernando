<?php

namespace App\Notifications\Channels;

use Minishlink\WebPush\MessageSentReport;
use NotificationChannels\WebPush\PushSubscription;
use NotificationChannels\WebPush\ReportHandler;
use NotificationChannels\WebPush\WebPushMessageInterface;
use RuntimeException;

/**
 * What happens after each browser push is sent (FR-30, NFR-10).
 *
 * The package only records a failed push. This adds the retry: a device that is gone for good
 * (the push service answers 404 or 410) is deleted by the package, and there is nothing to retry.
 * Any other failure, such as the push service being down or no internet, is thrown, so the queue
 * runs the job again later, up to 3 times, like email.
 */
class RetryingPushReportHandler extends ReportHandler
{
    public function handleReport(MessageSentReport $report, PushSubscription $subscription, WebPushMessageInterface $message): void
    {
        parent::handleReport($report, $subscription, $message);

        if (! $report->isSuccess() && ! $report->isSubscriptionExpired()) {
            // Only the host and status code: the full address contains the device's secret token.
            $host = parse_url($report->getEndpoint(), PHP_URL_HOST);
            $status = $report->getResponse()?->getStatusCode() ?? 'no answer';

            throw new RuntimeException("Push to {$host} failed ({$status}). The queue will try again.");
        }
    }
}
