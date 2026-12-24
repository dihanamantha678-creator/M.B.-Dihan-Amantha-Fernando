# 00 Shared

Owner: Everyone | Requirements: Used by all components | Files: 26

These are copies of the files in the main dmeas project, kept in the same folders. Edit the real project, not these copies.

## Files

| File | What it is |
| --- | --- |
| `app/Http/Controllers/Controller.php` | Controller |
| `app/Providers/AppServiceProvider.php` | Service provider |
| `app/Models/Concerns/KeyNamedAfterTable.php` | Model |
| `app/Support/Districts.php` | Helper class |
| `app/Support/Initials.php` | Helper class |
| `bootstrap/app.php` | App setup |
| `config/dmeas.php` | Config |
| `routes/web.php` | Routes |
| `routes/console.php` | Routes |
| `resources/views/layouts/app.blade.php` | View (Blade) |
| `resources/views/layouts/guest.blade.php` | View (Blade) |
| `resources/views/partials/flash.blade.php` | View (Blade) |
| `resources/views/partials/stat.blade.php` | View (Blade) |
| `resources/views/components/hero.blade.php` | View (Blade) |
| `resources/css/app.css` | CSS |
| `resources/js/app.js` | JavaScript |
| `database/migrations/0001_01_01_000001_create_cache_table.php` | Migration (table) |
| `database/migrations/0001_01_01_000002_create_jobs_table.php` | Migration (table) |
| `database/migrations/2026_12_24_110000_name_keys_after_their_tables.php` | Migration (table) |
| `database/migrations/2026_12_24_120000_name_link_table_keys_after_their_tables.php` | Migration (table) |
| `database/seeders/DatabaseSeeder.php` | Seeder (sample data) |
| `tests/Feature/DatabaseModelsTest.php` | Test |
| `tests/Feature/SeedDataTest.php` | Test |
| `tests/Feature/KeyNamesTest.php` | Test |
| `tests/Feature/ExampleTest.php` | Test |
| `tests/Unit/ExampleTest.php` | Test |

## Run this component's tests

In the main dmeas project folder:

```
php artisan test tests/Feature/DatabaseModelsTest.php tests/Feature/SeedDataTest.php tests/Feature/KeyNamesTest.php tests/Feature/ExampleTest.php tests/Unit/ExampleTest.php
```

