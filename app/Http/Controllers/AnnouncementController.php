<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\Department;
use App\Notifications\AnnouncementPosted;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Announcements to all departments or to one (C11, FR-61), highlighted until opened (FR-62). */
class AnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Announcement::class);
        $user = $request->user();

        return view('announcements.index', [
            'announcements' => Announcement::seenBy($user)
                ->withOpenedBy($user)
                ->with(['sender.department', 'sender.responseTeam', 'department'])
                ->latest()
                ->latest('announcement_id')
                ->paginate(20),
            'newCount' => Announcement::seenBy($user)->newFor($user)->count(),
        ]);
    }

    public function show(Request $request, Announcement $announcement): View
    {
        Gate::authorize('view', $announcement);
        $user = $request->user();

        // Opening it is what stops the highlight (FR-62), and the bell stops counting it.
        $announcement->markOpenedBy($user);
        $user->unreadNotifications()
            ->where('type', 'announcement')
            ->where('data->announcement_id', $announcement->id)
            ->update(['read_at' => now()]);

        return view('announcements.show', [
            'announcement' => $announcement->load(['sender.department', 'sender.responseTeam', 'department']),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Announcement::class);

        return view('announcements.create', ['departments' => Department::orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Announcement::class);

        $data = $request->validate([
            'to' => ['required', Rule::in(['all', ...Department::pluck('department_id')->map(fn ($id) => (string) $id)])],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:2000'],
        ], [
            'to.required' => 'Choose who the announcement is for.',
            'to.in' => 'Choose all departments or one of the departments in the list.',
            'title.required' => 'Give the announcement a title.',
            'title.max' => 'A title can be at most 120 characters.',
            'body.required' => 'Write the announcement.',
            'body.max' => 'An announcement can be at most 2,000 characters.',
        ]);

        $announcement = Announcement::create([
            'user_id' => $request->user()->id,
            'department_id' => $data['to'] === 'all' ? null : (int) $data['to'],
            'title' => $data['title'],
            'body' => $data['body'],
        ]);

        // The sender has read their own announcement, so it is not "new" for them.
        $announcement->markOpenedBy($request->user());

        $people = $announcement->audience();
        Notification::send($people, new AnnouncementPosted($announcement));
        ActivityLog::record('announcement.sent', "Sent \"{$announcement->title}\" to {$announcement->audienceLabel()}", $announcement);

        return redirect()->route('announcements.show', $announcement)->with('status', $people->isEmpty()
            ? 'Announcement saved. Nobody in that department has an account yet, so nobody was told.'
            : 'Announcement sent to '.$people->count().' '.Str::plural('person', $people->count()).'.');
    }
}
