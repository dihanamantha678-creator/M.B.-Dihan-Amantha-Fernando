# C11 Internal messaging and announcements

Owner: Nuwani | Requirements: FR-60 to FR-64 | Files: 27

These are copies of the files in the main dmeas project, kept in the same folders. Edit the real project, not these copies.

## Files

| File | What it is |
| --- | --- |
| `app/Http/Controllers/MessageController.php` | Controller |
| `app/Http/Controllers/AnnouncementController.php` | Controller |
| `app/Http/Controllers/IncidentShareController.php` | Controller |
| `app/Events/MessagePosted.php` | Event |
| `app/Events/IncidentShared.php` | Event |
| `app/Models/Message.php` | Model |
| `app/Models/Announcement.php` | Model |
| `app/Models/IncidentShare.php` | Model |
| `app/Notifications/AnnouncementPosted.php` | Notification |
| `app/Notifications/IncidentMessagePosted.php` | Notification |
| `app/Notifications/IncidentSharedWithDepartment.php` | Notification |
| `app/Policies/AnnouncementPolicy.php` | Policy (who may do what) |
| `resources/views/announcements/create.blade.php` | View (Blade) |
| `resources/views/announcements/index.blade.php` | View (Blade) |
| `resources/views/announcements/show.blade.php` | View (Blade) |
| `resources/views/announcements/partials/item.blade.php` | View (Blade) |
| `resources/views/incidents/partials/messages.blade.php` | View (Blade) |
| `resources/views/incidents/partials/share.blade.php` | View (Blade) |
| `database/migrations/2026_12_14_100016_create_messages_table.php` | Migration (table) |
| `database/migrations/2026_12_14_100017_create_announcements_table.php` | Migration (table) |
| `database/migrations/2026_12_23_100000_create_announcement_reads_table.php` | Migration (table) |
| `database/migrations/2026_12_23_110000_create_incident_shares_table.php` | Migration (table) |
| `database/seeders/CommunicationSeeder.php` | Seeder (sample data) |
| `tests/Feature/Messages/AnnouncementTest.php` | Test |
| `tests/Feature/Messages/IncidentThreadTest.php` | Test |
| `tests/Feature/Messages/LiveThreadTest.php` | Test |
| `tests/Feature/Messages/ShareIncidentTest.php` | Test |

## Routes (from routes/web.php)

```
line 105: Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
line 106: Route::get('/announcements/new', [AnnouncementController::class, 'create'])->name('announcements.create');
line 107: Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
line 108: Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show'])->whereNumber('announcement')->name('announcements.show');
line 111: Route::post('/reports/{incident}/messages', [MessageController::class, 'store'])
line 121: Route::post('/reports/{incident}/shares', [IncidentShareController::class, 'store'])
```

## Run this component's tests

In the main dmeas project folder:

```
php artisan test tests/Feature/Messages/AnnouncementTest.php tests/Feature/Messages/IncidentThreadTest.php tests/Feature/Messages/LiveThreadTest.php tests/Feature/Messages/ShareIncidentTest.php
```

## Check in a teammate's version

Their code does not have to match this code line by line. It has to pass these checks. Try each one in their running app.

- [ ] Only people working on an incident can read or post in its thread; a civilian gets 403
- [ ] Announcements go to all departments or to one, and officers see only theirs
- [ ] New messages and announcements are also emailed, with SMS copies saved
- [ ] New thread messages appear without a page refresh
- [ ] Sharing an incident adds the department and lets its officers open it

