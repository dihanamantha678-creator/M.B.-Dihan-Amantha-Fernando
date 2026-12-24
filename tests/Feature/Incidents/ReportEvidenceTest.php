<?php

namespace Tests\Feature\Incidents;

use App\Enums\MediaType;
use App\Enums\Role;
use App\Events\IncidentVerified;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Models\IncidentMedia;
use App\Models\StatusUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Evidence uploads (FR-14, FR-15), file checks (NFR-06) and who can see the files (NFR-07). */
class ReportEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private DisasterType $flood;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local'); // files go to a throw-away test folder, not the real storage
        // fake()->create() makes a file that reports the type we give it. (fake()->image() would need
        // PHP's GD library with JPEG support, which this PHP build does not have.)
        Event::fake([IncidentVerified::class]);
        $this->flood = DisasterType::create(['name' => 'Flood', 'slug' => 'flood', 'alert_radius_km' => 10]);
    }

    private function reportWith(array $files): array
    {
        return [
            'disaster_type_id' => $this->flood->id,
            'severity' => 3,
            'description' => 'Water is rising fast near the canal bridge.',
            'district' => 'Colombo',
            'latitude' => 6.9147,
            'longitude' => 79.8520,
            'location_note' => 'Kollupitiya, near the railway line',
            'media' => $files,
        ];
    }

    /** Sends a report with one photo and returns the saved file's row. */
    private function reportWithPhoto(User $reporter): IncidentMedia
    {
        $this->actingAs($reporter)->post('/reports', $this->reportWith([UploadedFile::fake()->create('flood.jpg', 200, 'image/jpeg')]));

        return IncidentMedia::latest('incident_media_id')->firstOrFail();
    }

    public function test_photos_and_videos_are_saved_privately_under_generated_names(): void
    {
        $reporter = User::factory()->create();

        $this->actingAs($reporter)->post('/reports', $this->reportWith([
            UploadedFile::fake()->create('flood.jpg', 200, 'image/jpeg'),
            UploadedFile::fake()->create('bridge.png', 200, 'image/png'),
            UploadedFile::fake()->create('water-rising.mp4', 3000, 'video/mp4'),
        ]))->assertSessionHasNoErrors();

        $incident = Incident::firstOrFail();
        $this->assertCount(3, $incident->media);

        $photo = $incident->media->firstWhere('original_name', 'flood.jpg');
        $this->assertSame(MediaType::Image, $photo->file_type);
        $this->assertSame('image/jpeg', $photo->mime_type);
        $this->assertSame($reporter->id, $photo->uploaded_by);

        // NFR-06: a random 40-letter name inside the report's own folder; the sender's name is not used.
        $this->assertMatchesRegularExpression("#^incidents/{$incident->id}/[A-Za-z0-9]{40}\\.jpg$#", $photo->path);
        Storage::disk('local')->assertExists($photo->path);

        $video = $incident->media->firstWhere('original_name', 'water-rising.mp4');
        $this->assertSame(MediaType::Video, $video->file_type);
        $this->assertSame(3000, $video->size_kb);
    }

    public function test_more_than_five_files_are_rejected(): void
    {
        $files = array_map(fn ($i) => UploadedFile::fake()->create("photo{$i}.jpg", 200, 'image/jpeg'), range(1, 6));

        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->reportWith($files))
            ->assertSessionHasErrors(['media' => 'You can attach up to 5 photos or videos.']);

        $this->assertSame(0, Incident::count());
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_a_renamed_exe_file_is_rejected(): void
    {
        // A real file that starts like a Windows program ("MZ"), named and sent as a JPG.
        $path = tempnam(sys_get_temp_dir(), 'dmeas');
        file_put_contents($path, "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF".str_repeat("\x00", 200));
        $disguised = new UploadedFile($path, 'holiday-photo.jpg', 'image/jpeg', null, true);

        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->reportWith([$disguised]))
            ->assertSessionHasErrors(['media.0' => 'holiday-photo.jpg is not a JPG, PNG or MP4 file.']);

        $this->assertSame(0, Incident::count());
    }

    public function test_a_21_mb_file_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->reportWith([UploadedFile::fake()->create('flood-video.mp4', 21 * 1024, 'video/mp4')]))
            ->assertSessionHasErrors(['media.0' => 'flood-video.mp4 is larger than 20 MB.']);

        $this->assertSame(0, Incident::count());
    }

    public function test_the_reporter_and_officers_can_open_the_evidence(): void
    {
        $media = $this->reportWithPhoto(User::factory()->create());
        $url = route('incidents.media.show', [$media->incident_id, $media->id]);

        $this->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs(User::factory()->create(['role' => Role::DepartmentOfficer]))->get($url)->assertOk();
        $this->actingAs(User::factory()->create(['role' => Role::GovernmentOfficer]))->get($url)->assertOk();
    }

    public function test_other_people_cannot_open_the_evidence(): void
    {
        $media = $this->reportWithPhoto(User::factory()->create());
        $url = route('incidents.media.show', [$media->incident_id, $media->id]);

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => Role::Responder]))->get($url)->assertForbidden();

        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_changing_the_file_number_in_the_address_does_not_open_another_reports_file(): void
    {
        $me = User::factory()->create();
        $myMedia = $this->reportWithPhoto($me);
        $theirMedia = $this->reportWithPhoto(User::factory()->create());

        // My own report number, with someone else's file number.
        $this->actingAs($me)
            ->get(route('incidents.media.show', [$myMedia->incident_id, $theirMedia->id]))
            ->assertNotFound();
    }

    public function test_the_report_page_shows_the_evidence(): void
    {
        $reporter = User::factory()->create();
        $this->actingAs($reporter)->post('/reports', $this->reportWith([
            UploadedFile::fake()->create('flood.jpg', 200, 'image/jpeg'),
            UploadedFile::fake()->create('water-rising.mp4', 500, 'video/mp4'),
        ]));
        $incident = Incident::with('media')->firstOrFail();

        $this->get("/reports/{$incident->id}")
            ->assertSee(route('incidents.media.show', [$incident, $incident->media[0]]))
            ->assertSee('flood.jpg')
            ->assertSee('<video', false);
    }

    public function test_saved_files_are_deleted_if_the_report_cannot_be_saved(): void
    {
        // Make a later step fail, after the files are already on disk.
        StatusUpdate::creating(fn () => throw new RuntimeException('Database stopped working'));

        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->reportWith([UploadedFile::fake()->create('flood.jpg', 200, 'image/jpeg')]))
            ->assertServerError();

        $this->assertSame(0, Incident::count());
        $this->assertSame(0, IncidentMedia::count());
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }
}
