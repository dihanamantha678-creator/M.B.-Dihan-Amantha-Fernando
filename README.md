# C06 Notification centre

Owner: Lakshan | Requirements: FR-24 to FR-30 | Files: 31

These are copies of the files in the main dmeas project, kept in the same folders. Edit the real project, not these copies.

## Files

| File | What it is |
| --- | --- |
| `app/Http/Controllers/AlertController.php` | Controller |
| `app/Http/Controllers/PushSubscriptionController.php` | Controller |
| `app/Http/Controllers/Admin/SmsLogController.php` | Controller |
| `app/Http/Requests/PushSubscriptionRequest.php` | Form request (validation) |
| `app/Notifications/DeliveredEverywhere.php` | Notification |
| `app/Notifications/Channels/RetryingPushReportHandler.php` | Notification |
| `app/Notifications/Channels/SimulatedSmsChannel.php` | Notification |
| `app/Notifications/IncidentStageUpdate.php` | Notification |
| `app/Listeners/NotifyAboutStageChange.php` | Listener |
| `app/Listeners/TurnOffPushOnLogout.php` | Listener |
| `app/Models/SmsLog.php` | Model |
| `app/Models/Notification.php` | Model |
| `app/Models/PushSubscription.php` | Model |
| `app/Console/Commands/PushTest.php` | Artisan command |
| `resources/views/alerts/index.blade.php` | View (Blade) |
| `resources/views/alerts/partials/item.blade.php` | View (Blade) |
| `resources/views/admin/sms/index.blade.php` | View (Blade) |
| `resources/js/bootstrap.js` | JavaScript |
| `resources/js/echo.js` | JavaScript |
| `resources/js/live.js` | JavaScript |
| `resources/js/push.js` | JavaScript |
| `routes/channels.php` | Routes |
| `config/broadcasting.php` | Config |
| `config/reverb.php` | Config |
| `database/migrations/2026_12_14_100012_create_sms_logs_table.php` | Migration (table) |
| `database/migrations/2026_12_14_100013_create_notifications_table.php` | Migration (table) |
| `database/migrations/2026_12_20_100000_create_push_subscriptions_table.php` | Migration (table) |
| `tests/Feature/Alerts/AlertCentreTest.php` | Test |
| `tests/Feature/Alerts/OfflineDeliveryTest.php` | Test |
| `tests/Feature/Live/ChannelAuthorizationTest.php` | Test |
| `tests/Feature/Live/LiveUpdatesTest.php` | Test |

## Routes (from routes/web.php)

```
line 71: Route::get('/alerts', [AlertController::class, 'index'])->name('alerts.index');
line 72: Route::patch('/alerts/{notification}/read', [AlertController::class, 'markRead'])->whereUuid('notification')->name('alerts.read');
line 73: Route::post('/alerts/read-all', [AlertController::class, 'markAllRead'])->name('alerts.read-all');
line 77: Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push.store');
line 78: Route::post('/push-subscriptions/check', [PushSubscriptionController::class, 'check'])->name('push.check');
line 79: Route::delete('/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');
line 186: Route::get('/sms', [SmsLogController::class, 'index'])->name('sms.index');
```

## Run this component's tests

In the main dmeas project folder:

```
php artisan test tests/Feature/Alerts/AlertCentreTest.php tests/Feature/Alerts/OfflineDeliveryTest.php tests/Feature/Live/ChannelAuthorizationTest.php tests/Feature/Live/LiveUpdatesTest.php
```

## Check in a teammate's version

Their code does not have to match this code line by line. It has to pass these checks. Try each one in their running app.

- [ ] Every alert is saved before it is broadcast, so users who were offline see it at their next login
- [ ] Each alert also goes by email and as a simulated SMS row in sms_logs
- [ ] Private channels check who may listen, in routes/channels.php
- [ ] Alerts can be marked as read one at a time, or all at once
- [ ] A stage change notifies the reporter and people nearby, but not the person who made it
- [ ] Live events use ShouldBroadcastNow, or a queue worker is running, so they actually arrive


## Also in this component

| File | What it is |
| --- | --- |
| `public/sw.js` | Service worker that shows browser push notifications |
| `public/icons/dmeas-192.png` | Icon on push notifications |
| `public/icons/dmeas-badge-96.png` | Small badge icon on push notifications |
