<?php

namespace Tests\Feature\Alerts;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Models\Alert;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\SmsLog;
use App\Models\User;
use App\Notifications\Channels\RetryingPushReportHandler;
use App\Notifications\Channels\SimulatedSmsChannel;
use App\Notifications\IncidentStageUpdate;
use App\Notifications\NearbyIncidentAlert;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\RoutingRuleSeeder;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\MessageSentReport;
use NotificationChannels\WebPush\PushSubscription;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;
use RuntimeException;
use Tests\TestCase;

/**
 * Every message reaches people who are not on the site (supervisor's requirement):
 * stage updates by email and SMS (FR-29), and browser push for everything (FR-30, NFR-10).
 */
class OfflineDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME_DEVICE = 'https://fcm.googleapis.com/fcm/send/device-one-token';

    private User $govOfficer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class]);
        $this->govOfficer = User::factory()->create(['role' => Role::GovernmentOfficer]);
    }

    private function fire(): Incident
    {
        return Incident::factory()->create(['disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id')]);
    }

    private function neighbour(array $attributes = []): User
    {
        return User::factory()->create(['latitude' => 6.9192, 'longitude' => 79.8520, ...$attributes]); // 500 m away
    }

    /** What the browser sends from PushSubscription.toJSON(). */
    private function device(string $endpoint = self::CHROME_DEVICE): array
    {
        return [
            'endpoint' => $endpoint,
            'keys' => ['p256dh' => 'BPublicKeyOfTheBrowser', 'auth' => 'secret-auth'],
            'content_encoding' => 'aes128gcm',
        ];
    }

    // ---------- Stage updates by email and SMS (FR-29) ----------

    public function test_stage_updates_also_go_by_email_and_text_message(): void
    {
        Notification::fake();
        $fire = $this->fire();

        $this->actingAs($this->govOfficer)->post("/reports/{$fire->id}/verify");

        Notification::assertSentTo($fire->reporter, IncidentStageUpdate::class,
            fn ($update, $channels) => $channels === ['database', 'broadcast', 'mail', SimulatedSmsChannel::class]);
    }

    public function test_the_reporter_gets_a_text_message_for_each_stage(): void
    {
        $fire = $this->fire();

        $this->actingAs($this->govOfficer)->post("/reports/{$fire->id}/verify");
        $this->actingAs($this->govOfficer)->patch("/reports/{$fire->id}/stage", [
            'from' => IncidentStatus::UnderInvestigation->value,
            'status' => IncidentStatus::Closed->value,
            'note' => 'Put out by the fire service.',
        ]);

        $this->assertSame([
            "DMEAS UPDATE: Your report #{$fire->id}. It was verified by a government officer and sent to the departments that handle it.",
            "DMEAS UPDATE: Your report #{$fire->id}. It is closed: the situation is resolved.",
        ], SmsLog::where('user_id', $fire->reporter->id)->orderBy('sms_log_id')->pluck('message')->all());
    }

    public function test_the_update_email_says_what_happened_and_where_to_look(): void
    {
        $fire = $this->fire();
        $fire->update(['status' => IncidentStatus::ResponseDispatched]);
        $reporter = $fire->reporter;

        $mail = (new IncidentStageUpdate($fire, true))->toMail($reporter);
        $this->assertSame("DMEAS update: Your report #{$fire->id} (".IncidentStatus::ResponseDispatched->label().')', $mail->subject);
        $this->assertSame('Help is on the way: a response team has been sent.', $mail->introLines[0]);
        $this->assertSame(route('incidents.show', $fire), $mail->actionUrl);

        // A neighbour can't open someone else's report, so their email points to the Alerts page.
        $this->assertSame(route('alerts.index'), (new IncidentStageUpdate($fire, false))->toMail($this->neighbour())->actionUrl);
    }

    public function test_an_update_keeps_the_stage_it_was_sent_about(): void
    {
        $fire = $this->fire();
        $fire->update(['status' => IncidentStatus::UnderInvestigation]);
        $update = new IncidentStageUpdate($fire, true);

        // The incident moves on before the queued email goes out.
        $fire->update(['status' => IncidentStatus::Closed]);

        $this->assertSame('under_investigation', $update->toArray($fire->reporter)['status']);
        $this->assertStringContainsString('('.IncidentStatus::UnderInvestigation->label().')', $update->toMail($fire->reporter)->subject);
    }

    public function test_updates_are_saved_first_and_email_waits_in_its_queue(): void
    {
        Queue::fake();
        $fire = $this->fire();

        $fire->reporter->notify(new IncidentStageUpdate($fire, true));

        Queue::assertPushed(SendQueuedNotifications::class, fn ($job) => $job->channels === ['database'] && $job->connection === 'sync');
        Queue::assertPushedOn('mail', SendQueuedNotifications::class, fn ($job) => $job->channels === ['mail'] && $job->tries === 3);
    }

    // ---------- Browser push (FR-30) ----------

    public function test_a_person_can_turn_on_push_for_a_device(): void
    {
        $person = User::factory()->create();

        $this->actingAs($person)->postJson('/push-subscriptions', $this->device())
            ->assertOk()->assertExactJson(['on' => true])
            ->assertSessionHas('push_endpoint', self::CHROME_DEVICE);

        $device = $person->pushSubscriptions()->sole();
        $this->assertSame(self::CHROME_DEVICE, $device->endpoint);
        $this->assertSame('BPublicKeyOfTheBrowser', $device->public_key);
        $this->assertDatabaseHas('activity_logs', ['action' => 'push.turned_on', 'user_id' => $person->id]);
    }

    public function test_only_real_browser_push_services_are_accepted(): void
    {
        $person = User::factory()->create();

        foreach (['https://attacker.example.com/collect', 'http://fcm.googleapis.com/fcm/send/x', 'https://fcm.googleapis.com.evil.net/x'] as $endpoint) {
            $this->actingAs($person)->postJson('/push-subscriptions', $this->device($endpoint))
                ->assertUnprocessable()->assertJsonValidationErrorFor('endpoint');
        }
        foreach (['https://updates.push.services.mozilla.com/wpush/v2/x', 'https://wns2-par02p.notify.windows.com/w/?token=x', 'https://web.push.apple.com/x'] as $endpoint) {
            $this->actingAs($person)->postJson('/push-subscriptions', $this->device($endpoint))->assertOk();
        }

        $this->assertSame(3, $person->pushSubscriptions()->count());
        $this->postJson('/logout');
        $this->postJson('/push-subscriptions', $this->device())->assertUnauthorized();
    }

    public function test_checking_never_turns_push_on_or_takes_someone_elses_device(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $owner->updatePushSubscription(self::CHROME_DEVICE, 'old-key', 'old-auth', 'aes128gcm');

        $this->actingAs($other)->postJson('/push-subscriptions/check', $this->device())->assertExactJson(['on' => false]);
        $this->actingAs($other)->postJson('/push-subscriptions/check', $this->device('https://fcm.googleapis.com/fcm/send/new'))
            ->assertExactJson(['on' => false]);
        $this->assertSame(0, $other->pushSubscriptions()->count());

        // The owner's check refreshes the browser's keys.
        $this->actingAs($owner)->postJson('/push-subscriptions/check', $this->device())->assertExactJson(['on' => true]);
        $this->assertSame('BPublicKeyOfTheBrowser', $owner->pushSubscriptions()->sole()->public_key);
    }

    public function test_pressing_turn_on_on_a_shared_device_moves_it_to_that_person(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $first->updatePushSubscription(self::CHROME_DEVICE, 'key', 'auth', 'aes128gcm');

        $this->actingAs($second)->postJson('/push-subscriptions', $this->device())->assertOk();

        $this->assertSame(0, $first->pushSubscriptions()->count());
        $this->assertSame(1, $second->pushSubscriptions()->count());
    }

    public function test_turning_off_only_removes_your_own_device(): void
    {
        $owner = User::factory()->create();
        $owner->updatePushSubscription(self::CHROME_DEVICE, 'key', 'auth', 'aes128gcm');

        $this->actingAs(User::factory()->create())->deleteJson('/push-subscriptions', ['endpoint' => self::CHROME_DEVICE])->assertOk();
        $this->assertSame(1, $owner->pushSubscriptions()->count());

        $this->actingAs($owner)->deleteJson('/push-subscriptions', ['endpoint' => self::CHROME_DEVICE])->assertExactJson(['on' => false]);
        $this->assertSame(0, $owner->pushSubscriptions()->count());
    }

    public function test_logging_out_turns_off_that_device_only(): void
    {
        $person = User::factory()->create();
        $person->updatePushSubscription('https://fcm.googleapis.com/fcm/send/phone', 'key', 'auth', 'aes128gcm');
        $this->actingAs($person)->postJson('/push-subscriptions', $this->device())->assertOk();

        $this->post('/logout');

        $this->assertSame(['https://fcm.googleapis.com/fcm/send/phone'], $person->pushSubscriptions()->pluck('endpoint')->all());
    }

    public function test_messages_are_pushed_only_to_people_with_a_device_turned_on(): void
    {
        Notification::fake();
        $withDevice = $this->neighbour(['email' => 'nimal@gmail.com']);
        $withDevice->updatePushSubscription(self::CHROME_DEVICE, 'key', 'auth', 'aes128gcm');
        $without = $this->neighbour(['email' => 'kumari@gmail.com']);

        $this->actingAs($this->govOfficer)->post("/reports/{$this->fire()->id}/verify");

        Notification::assertSentTo($withDevice, NearbyIncidentAlert::class, fn ($alert, $channels) => in_array(WebPushChannel::class, $channels, true));
        Notification::assertSentTo($without, NearbyIncidentAlert::class, fn ($alert, $channels) => ! in_array(WebPushChannel::class, $channels, true));
    }

    public function test_push_waits_in_its_own_queue_with_three_tries(): void
    {
        Queue::fake();
        $person = $this->neighbour();
        $person->updatePushSubscription(self::CHROME_DEVICE, 'key', 'auth', 'aes128gcm');
        $fire = Incident::factory()->verified()->create(['disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id')]);

        Alert::issueFor($fire, $this->govOfficer);

        Queue::assertPushedOn('push', SendQueuedNotifications::class, fn ($job) => $job->channels === [WebPushChannel::class] && $job->tries === 3);
    }

    public function test_the_push_notification_says_what_and_opens_the_right_page(): void
    {
        $person = $this->neighbour();
        $fire = $this->fire();
        $this->actingAs($this->govOfficer)->post("/reports/{$fire->id}/verify");
        $alert = new NearbyIncidentAlert($fire->alerts()->sole());

        $push = $alert->toWebPush($person, $alert);
        $payload = $push->toArray();

        $this->assertSame('Fire near your home', $payload['title']);
        $this->assertStringStartsWith("{$fire->placeName()}, 500 m from your home.", $payload['body']);
        $this->assertSame('/icons/dmeas-192.png', $payload['icon']);
        $this->assertSame("dmeas-alert-{$fire->id}", $payload['tag']);
        $this->assertSame(['url' => route('alerts.index')], $payload['data']);
        $this->assertSame(['TTL' => 86400, 'topic' => "dmeas-alert-{$fire->id}", 'urgency' => 'high'], $push->getOptions());

        // The reporter's update opens their report.
        $update = new IncidentStageUpdate($fire->fresh(), true);
        $this->assertSame(['url' => route('incidents.show', $fire)], $update->toWebPush($fire->reporter, $update)->toArray()['data']);
    }

    public function test_a_failed_push_is_retried_but_a_device_that_is_gone_is_deleted(): void
    {
        $person = User::factory()->create();
        $device = $person->updatePushSubscription(self::CHROME_DEVICE, 'key', 'auth', 'aes128gcm');
        $handler = app(RetryingPushReportHandler::class);
        $report = fn (int $status) => new MessageSentReport(
            new Request('POST', self::CHROME_DEVICE), new Response($status), $status < 300, "Status {$status}"
        );

        $handler->handleReport($report(201), $device, new WebPushMessage); // sent: nothing happens

        try {
            $handler->handleReport($report(503), $device, new WebPushMessage);
            $this->fail('A push service that is down should make the job run again.');
        } catch (RuntimeException $error) {
            $this->assertSame('Push to fcm.googleapis.com failed (503). The queue will try again.', $error->getMessage());
        }
        $this->assertModelExists($device);

        $handler->handleReport($report(410), $device, new WebPushMessage); // the browser removed it
        $this->assertModelMissing($device);
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_the_push_test_command_checks_before_sending_anything(): void
    {
        $this->artisan('dmeas:push-test', ['email' => 'nobody@example.com'])
            ->expectsOutput('No account has that email address.')
            ->assertFailed();

        $person = User::factory()->create(['name' => 'Kamala Silva']);
        $this->artisan('dmeas:push-test', ['email' => $person->email])
            ->expectsOutputToContain('Kamala Silva has not turned on alerts on any device.')
            ->assertFailed();
    }

    public function test_the_alerts_page_offers_push_only_when_the_server_has_keys(): void
    {
        $person = User::factory()->create();

        config(['webpush.vapid.public_key' => null]);
        $this->actingAs($person)->get('/alerts')->assertDontSee('data-push-key', false);

        config(['webpush.vapid.public_key' => 'BTestPublicKey']);
        $this->actingAs($person)->get('/alerts')
            ->assertSee('data-push-key="BTestPublicKey"', false)
            ->assertSee('Alerts on this device');
    }
}
