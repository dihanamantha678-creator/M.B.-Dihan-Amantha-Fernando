<?php

namespace Tests\Feature\Alerts;

use App\Enums\Role;
use App\Models\Alert;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\SmsLog;
use App\Models\User;
use App\Notifications\Channels\SimulatedSmsChannel;
use App\Notifications\NearbyIncidentAlert;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\DisasterTypeSeeder;
use Database\Seeders\RoutingRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Alerting people near a verified incident (C05, C06: FR-20 to FR-26, NFR-09, NFR-10) and the admin settings (FR-22). */
class NearbyAlertTest extends TestCase
{
    use RefreshDatabase;

    // Every test incident is at the factory's point in Colombo: 6.9147, 79.8520.
    private const LAT = 6.9147;

    private const LNG = 79.8520;

    private User $govOfficer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([DepartmentSeeder::class, DisasterTypeSeeder::class, RoutingRuleSeeder::class]);
        $this->govOfficer = User::factory()->create(['role' => Role::GovernmentOfficer]);
    }

    /** A person whose home is about $km north of the incident (0.009 degrees of latitude is about 1 km). */
    private function livingKmAway(float $km, array $attributes = []): User
    {
        return User::factory()->create([
            'latitude' => self::LAT + 0.009 * $km,
            'longitude' => self::LNG,
            ...$attributes,
        ]);
    }

    private function report(string $slug): Incident
    {
        return Incident::factory()->create(['disaster_type_id' => DisasterType::where('slug', $slug)->value('disaster_type_id')]);
    }

    private function verify(Incident $incident)
    {
        return $this->actingAs($this->govOfficer)->post("/reports/{$incident->id}/verify");
    }

    /** All disaster types as the settings form sends them, unchanged. */
    private function currentSettings(): array
    {
        return DisasterType::all()->mapWithKeys(fn (DisasterType $type) => [$type->id => [
            'alert_radius_km' => (float) $type->alert_radius_km,
            'safety_instructions' => $type->safety_instructions,
        ]])->all();
    }

    public function test_verifying_a_report_alerts_everyone_whose_home_is_inside_the_radius(): void
    {
        $near = $this->livingKmAway(0.5);
        $far = $this->livingKmAway(5);                          // a fire's radius is 2 km
        $away = $this->livingKmAway(0.5, ['is_active' => false]); // deactivated account
        $noHome = User::factory()->create();                     // no home location saved
        $fire = $this->report('fire');

        $this->verify($fire)->assertSessionHasNoErrors();

        // One alert for the incident, with a copy of its words (FR-23).
        $alert = $fire->alerts()->sole();
        $this->assertSame('2.00', $alert->radius_km);
        $this->assertSame(1, $alert->recipients_count);
        $this->assertSame("Fire {$fire->wherePhrase()}. Severity {$fire->severity->value}: {$fire->severity->label()}.", $alert->message);
        $this->assertSame(DisasterType::where('slug', 'fire')->value('safety_instructions'), $alert->safety_instructions);
        $this->assertDatabaseHas('activity_logs', ['action' => 'alert.sent', 'subject_id' => $fire->id]);

        // Saved in the nearby person's inbox (FR-27), and nobody else's.
        $saved = $near->notifications()->sole();
        $this->assertSame('alert', $saved->type);
        $this->assertSame('Fire near your home', $saved->data['title']);
        $this->assertSame(0.5, $saved->data['distance_km']);
        $this->assertSame($alert->safety_instructions, $saved->data['safety_instructions']);
        foreach ([$far, $away, $noHome] as $other) {
            $this->assertSame(0, $other->notifications()->count());
        }
    }

    public function test_each_disaster_type_uses_its_own_radius(): void
    {
        $fiveKm = $this->livingKmAway(5);

        $this->verify($this->report('fire'));  // 2 km: not reached
        $this->verify($this->report('flood')); // 10 km: reached

        $this->assertSame(['Flood near your home'], $fiveKm->notifications()->get()->pluck('data.title')->all());
    }

    public function test_alerts_go_by_email_and_sms_but_never_to_a_test_address(): void
    {
        Notification::fake();
        $real = $this->livingKmAway(0.5, ['email' => 'nimal.perera@gmail.com']);
        $demo = $this->livingKmAway(0.5, ['email' => 'civilian7@dmeas.test']);
        $noPhone = $this->livingKmAway(0.5, ['email' => 'kumari@gmail.com', 'phone' => null]);

        $this->verify($this->report('fire'));

        Notification::assertSentTo($real, NearbyIncidentAlert::class,
            fn ($alert, $channels) => $channels === ['database', 'broadcast', 'mail', SimulatedSmsChannel::class]);
        Notification::assertSentTo($demo, NearbyIncidentAlert::class,
            fn ($alert, $channels) => $channels === ['database', 'broadcast', SimulatedSmsChannel::class]);
        Notification::assertSentTo($noPhone, NearbyIncidentAlert::class,
            fn ($alert, $channels) => $channels === ['database', 'broadcast', 'mail']);
    }

    public function test_the_text_message_is_recorded_and_fits_one_sms(): void
    {
        $person = $this->livingKmAway(0.5, ['phone' => '0771234567']);
        $fire = $this->report('fire');

        $this->verify($fire);

        $sms = SmsLog::where('user_id', $person->id)->sole();
        $this->assertSame('0771234567', $sms->phone);
        $this->assertSame($fire->alerts()->value('alert_id'), $sms->alert_id);
        $this->assertStringStartsWith('DMEAS ALERT: Fire near you,', $sms->message);
        $this->assertLessThanOrEqual(160, mb_strlen($sms->message));
    }

    public function test_the_inbox_copy_is_saved_at_once_and_email_waits_in_its_own_queue(): void
    {
        Queue::fake();
        $this->livingKmAway(0.5, ['email' => 'nimal.perera@gmail.com']);
        $fire = Incident::factory()->verified()->create(['disaster_type_id' => DisasterType::where('slug', 'fire')->value('disaster_type_id')]);

        Alert::issueFor($fire, $this->govOfficer);

        // NFR-09: the inbox copy runs on the "sync" connection, at once, before anything is sent.
        Queue::assertPushed(SendQueuedNotifications::class, fn ($job) => $job->channels === ['database'] && $job->connection === 'sync');
        // FR-25, NFR-10: email waits in the "mail" queue and is tried up to 3 times.
        Queue::assertPushedOn('mail', SendQueuedNotifications::class, fn ($job) => $job->channels === ['mail'] && $job->tries === 3);
    }

    public function test_an_incident_is_alerted_only_once(): void
    {
        $person = $this->livingKmAway(0.5);
        $fire = $this->report('fire');
        $this->verify($fire);

        $this->assertNull(Alert::issueFor($fire->fresh(), $this->govOfficer));

        $this->assertSame(1, $fire->alerts()->count());
        $this->assertSame(1, $person->notifications()->count());
    }

    public function test_the_alert_is_sent_live_on_the_persons_own_channel(): void
    {
        Event::fake([BroadcastNotificationCreated::class]);
        $person = $this->livingKmAway(0.5);

        $this->verify($this->report('fire'));

        Event::assertDispatched(BroadcastNotificationCreated::class, function (BroadcastNotificationCreated $event) use ($person) {
            $channels = collect($event->broadcastOn())->map->name;
            $data = $event->broadcastWith();

            return $event->notifiable->is($person)
                && $channels->contains("private-App.Models.User.{$person->id}")
                && $data['kind'] === 'alert'
                && $data['title'] === 'Fire near your home'
                && $data['unread'] === 1; // already saved when the live message goes
        });
    }

    public function test_admins_can_change_the_alert_radius_and_advice(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $fireType = DisasterType::where('slug', 'fire')->first();
        $person = $this->livingKmAway(2.5); // outside 2 km, inside 3 km

        $oldAdvice = $fireType->safety_instructions;
        $earlier = $this->report('fire');
        $this->verify($earlier);
        $this->assertSame(0, $earlier->alerts()->value('recipients_count'));

        $settings = $this->currentSettings();
        $settings[$fireType->id] = ['alert_radius_km' => 3, 'safety_instructions' => 'Stay away from the smoke.'];
        $this->actingAs($admin)->put('/admin/disaster-types', ['types' => $settings])
            ->assertSessionHas('status', 'Saved. Fire: radius 2 to 3 km, new safety advice. New alerts use these settings.');
        $this->assertDatabaseHas('activity_logs', ['action' => 'alerts.settings_updated']);

        $later = $this->report('fire');
        $this->verify($later);

        $this->assertSame('3.00', $later->alerts()->value('radius_km'));
        $this->assertSame('Stay away from the smoke.', $person->notifications()->sole()->data['safety_instructions']);
        // The earlier alert keeps the words it was sent with (FR-23).
        $this->assertSame($oldAdvice, $earlier->alerts()->value('safety_instructions'));
    }

    public function test_alert_settings_are_checked_and_only_admins_may_change_them(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin]);
        $fireType = DisasterType::where('slug', 'fire')->first();
        $settings = $this->currentSettings();
        $settings[$fireType->id] = ['alert_radius_km' => 0, 'safety_instructions' => ''];

        $this->actingAs($admin)->put('/admin/disaster-types', ['types' => $settings])
            ->assertSessionHasErrors([
                "types.{$fireType->id}.alert_radius_km" => 'The alert radius for Fire must be between 0.5 and 50 km.',
                "types.{$fireType->id}.safety_instructions" => 'Write the safety advice for Fire.',
            ]);
        $this->assertSame('2.00', $fireType->fresh()->alert_radius_km); // unchanged

        foreach ([Role::Civilian, Role::GovernmentOfficer, Role::DepartmentOfficer] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get('/admin/disaster-types')->assertForbidden();
            $this->actingAs($user)->get('/admin/sms')->assertForbidden();
        }
    }

    public function test_admins_can_read_the_sms_log(): void
    {
        $this->livingKmAway(0.5, ['name' => 'Kamala Silva', 'phone' => '0779998887']);
        $this->verify($this->report('fire'));

        $this->actingAs(User::factory()->create(['role' => Role::Admin]))->get('/admin/sms')->assertOk()
            ->assertSee('Kamala Silva')
            ->assertSee('0779998887')
            ->assertSee('DMEAS ALERT: Fire near you');
    }
}
