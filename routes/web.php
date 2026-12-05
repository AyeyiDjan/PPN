<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Private Personal Network Routes
|--------------------------------------------------------------------------
*/

// Home Feed
Route::view('/', 'dashboard')->name('dashboard');

// Contacts & Global Search
Route::get('/contacts', function () {
    return view('placeholder', [
        'title' => 'Contacts',
        'subtitle' => 'Browse, filter, and manage everyone in your private network.',
        'icon' => 'bi-people-fill',
        'description' => 'The full searchable Contacts directory is coming soon. Launch the step-by-step New Contact wizard modal or preview editing a contact below.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Contacts', 'url' => null],
        ],
        'actions' => [
            ['label' => 'New Contact', 'modal' => '#contactWizardModal', 'mode' => 'create', 'icon' => 'bi-person-plus-fill', 'variant' => 'btn-custom-primary'],
            ['label' => 'Preview Edit Contact', 'url' => route('contacts.edit', 1), 'icon' => 'bi-pencil', 'variant' => 'btn-custom-secondary'],
            ['label' => 'Import Contacts', 'modal' => '#importContactsModal', 'icon' => 'bi-file-earmark-arrow-up', 'variant' => 'btn-custom-light'],
        ],
    ]);
})->name('contacts.index');

Route::get('/search', function () {
    $q = request('q');

    return view('placeholder', [
        'title' => $q ? 'Search: ' . $q : 'Global Search',
        'subtitle' => 'Instant search across names, nicknames, notes, tags, companies, and locations.',
        'icon' => 'bi-search',
        'description' => 'Grouped search results (People, Notes, Tags, Places) are coming soon.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Search', 'url' => null],
        ],
    ]);
})->name('search');

// Add & Edit Contact Forms + Preview Handlers
Route::get('/contacts/create', function () {
    return redirect()->route('contacts.index')->with('open_contact_wizard', true);
})->name('contacts.create');

Route::post('/contacts', function (Request $request) {
    $validated = $request->validate([
        'full_name' => ['required', 'string', 'max:255'],
    ]);

    $message = 'Contact "' . $validated['full_name'] . '" saved (UI preview — database persistence will be wired in backend phase).';

    if ($request->boolean('from_modal')) {
        return back()
            ->with('success', $message)
            ->with('open_contact_wizard', $request->boolean('save_and_new'));
    }

    if ($request->boolean('save_and_new')) {
        return redirect()->route('contacts.create')->with('success', $message);
    }

    return redirect()->route('contacts.index')->with('success', $message);
})->name('contacts.store');

Route::get('/contacts/{contact}/edit', function () {
    return view('contacts.edit', [
        'contact' => config('ppn.sample_edit_contact'),
    ]);
})->name('contacts.edit');

Route::put('/contacts/{contact}', function (Request $request, int $contact) {
    $validated = $request->validate([
        'full_name' => ['required', 'string', 'max:255'],
    ]);

    return redirect()->route('contacts.edit', $contact)
        ->with('success', 'Changes for "' . $validated['full_name'] . '" saved (UI preview).');
})->name('contacts.update');

// Activity Log & Interaction Notes
Route::get('/activity', function () {
    return view('placeholder', [
        'title' => 'Activity Log',
        'subtitle' => 'Chronological feed of interactions, notes, favors, gift ideas, and life updates.',
        'icon' => 'bi-journal-text',
        'description' => 'The full chronological interaction timeline and Activity Log table are coming soon. You can log or edit an interaction now.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Activity Log', 'url' => null],
        ],
        'actions' => [
            ['label' => 'Log Interaction', 'modal' => '#interactionModal', 'mode' => 'create', 'icon' => 'bi-journal-plus', 'variant' => 'btn-custom-primary'],
            [
                'label' => 'Preview Edit Interaction',
                'modal' => '#interactionModal',
                'mode' => 'edit',
                'icon' => 'bi-pencil',
                'variant' => 'btn-custom-secondary',
                'fields' => [
                    'contact_id' => 1,
                    'type' => 'Meeting',
                    'summary' => 'Coffee catch-up in Victoria Island',
                    'notes' => 'Discussed Q1 product roadmap and shared intro to design lead.',
                ],
            ],
        ],
    ]);
})->name('activity.index');

Route::post('/interactions', function (Request $request) {
    $request->validate([
        'contact_id' => ['required'],
        'type' => ['required', 'string'],
        'occurred_at' => ['required', 'string'],
        'notes' => ['required', 'string'],
    ]);

    return back()->with('success', 'Interaction logged (UI preview).');
})->name('interactions.store');

// Circles, Tags & Custom Fields
Route::get('/circles', function () {
    return view('placeholder', [
        'title' => 'Circles & Tags',
        'subtitle' => 'Organize your network into circles, custom tags, and reusable profile fields.',
        'icon' => 'bi-tags-fill',
        'description' => 'Circles & Tags management cards are coming soon. Launch any creation or edit modal below.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Circles & Tags', 'url' => null],
        ],
        'actions' => [
            ['label' => 'New Circle', 'modal' => '#circleModal', 'mode' => 'create', 'icon' => 'bi-collection', 'variant' => 'btn-custom-primary'],
            [
                'label' => 'Preview Edit Circle',
                'modal' => '#circleModal',
                'mode' => 'edit',
                'icon' => 'bi-pencil',
                'variant' => 'btn-custom-secondary',
                'fields' => [
                    'name' => 'Close Friends',
                    'color' => '#B4F105',
                    'icon' => 'bi-people-fill',
                    'cadence_days' => '30',
                    'description' => 'Trusted inner circle friends to catch up with monthly.',
                ],
            ],
            ['label' => 'New Tag', 'modal' => '#tagModal', 'mode' => 'create', 'icon' => 'bi-tag', 'variant' => 'btn-custom-light'],
            ['label' => 'Define Custom Attribute', 'modal' => '#customFieldModal', 'mode' => 'create', 'icon' => 'bi-sliders', 'variant' => 'btn-custom-light'],
        ],
    ]);
})->name('circles.index');

Route::post('/circles', function (Request $request) {
    $validated = $request->validate(['name' => ['required', 'string', 'max:100']]);

    return back()->with('success', 'Circle "' . $validated['name'] . '" saved (UI preview).');
})->name('circles.store');

Route::post('/tags', function (Request $request) {
    $validated = $request->validate(['name' => ['required', 'string', 'max:80']]);

    return back()->with('success', 'Tag "' . $validated['name'] . '" saved (UI preview).');
})->name('tags.store');

Route::post('/custom-fields', function (Request $request) {
    $validated = $request->validate(['label' => ['required', 'string', 'max:100']]);

    return back()->with('success', 'Custom attribute "' . $validated['label'] . '" saved (UI preview).');
})->name('custom-fields.store');

// Relationships, Network Map & Pathfinder
Route::get('/network', function () {
    $ppn = config('ppn');
    $contacts = collect($ppn['contacts'] ?? [])->map(function (array $contact) {
        $contact['avatar'] = asset($contact['avatar']);
        $contact['edit_url'] = route('contacts.edit', $contact['id']);

        return $contact;
    })->values()->all();

    $networkPayload = [
        'owner' => [
            'id' => 'owner',
            'name' => $ppn['owner']['name'] ?? 'Owner',
            'first_name' => $ppn['owner']['first_name'] ?? 'You',
            'email' => $ppn['owner']['email'] ?? '',
            'avatar' => asset($ppn['owner']['avatar'] ?? 'assets/images/avatar.png'),
            'settings_url' => route('settings.index'),
        ],
        'circles' => $ppn['circles'] ?? [],
        'contacts' => $contacts,
        'relationships' => $ppn['relationships'] ?? [],
        'owner_links' => $ppn['owner_links'] ?? [],
    ];

    return view('network.index', [
        'networkPayload' => $networkPayload,
    ]);
})->name('network.index');

Route::post('/relationships', function (Request $request) {
    $request->validate([
        'contact_a_id' => ['required'],
        'contact_b_id' => ['required'],
        'relationship_type' => ['required', 'string'],
    ]);

    return back()->with('success', 'Bidirectional relationship linked (UI preview).');
})->name('relationships.store');

Route::post('/relationship-types', function (Request $request) {
    $validated = $request->validate([
        'forward_label' => ['required', 'string', 'max:80'],
        'reciprocal_label' => ['required', 'string', 'max:80'],
    ]);

    return back()->with('success', 'Relationship type "' . $validated['forward_label'] . ' / ' . $validated['reciprocal_label'] . '" saved (UI preview).');
})->name('relationship-types.store');

// Reminders, Reconnect Queue & Notifications
Route::get('/reminders', function () {
    return view('placeholder', [
        'title' => 'Reminders',
        'subtitle' => 'Birthdays, anniversaries, milestones, and one-time follow-ups.',
        'icon' => 'bi-bell-fill',
        'description' => 'The full Reminders timeline and calendar feed screen are coming soon. Create or edit reminders below.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Reminders', 'url' => null],
        ],
        'actions' => [
            ['label' => 'Add Reminder', 'modal' => '#reminderModal', 'mode' => 'create', 'icon' => 'bi-alarm', 'variant' => 'btn-custom-primary'],
            [
                'label' => 'Preview Edit Reminder',
                'modal' => '#reminderModal',
                'mode' => 'edit',
                'icon' => 'bi-pencil',
                'variant' => 'btn-custom-secondary',
                'fields' => [
                    'contact_id' => 6,
                    'type' => 'One-Time Follow-Up',
                    'title' => 'Ask Sarah how her product launch went',
                    'remind_date' => '2026-12-15',
                    'recurrence' => 'none',
                    'notes' => 'Check in on London launch metrics.',
                ],
            ],
        ],
    ]);
})->name('reminders.index');

Route::post('/reminders', function (Request $request) {
    $validated = $request->validate([
        'contact_id' => ['required'],
        'title' => ['required', 'string', 'max:255'],
        'remind_date' => ['required', 'string'],
    ]);

    return back()->with('success', 'Reminder "' . $validated['title'] . '" saved (UI preview).');
})->name('reminders.store');

Route::get('/reconnect', function () {
    return view('placeholder', [
        'title' => 'Reconnect Queue',
        'subtitle' => 'Contacts due or overdue for a check-in based on your cadence rules.',
        'icon' => 'bi-arrow-repeat',
        'description' => 'The full Reconnect Queue table is coming soon. Log a check-in or snooze a contact below.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Reconnect Queue', 'url' => null],
        ],
        'actions' => [
            ['label' => 'Log Check-In', 'modal' => '#checkinModal', 'mode' => 'create', 'icon' => 'bi-check2-circle', 'variant' => 'btn-custom-primary'],
            [
                'label' => 'Snooze Check-In',
                'modal' => '#checkinModal',
                'mode' => 'edit',
                'icon' => 'bi-clock-history',
                'variant' => 'btn-custom-secondary',
                'fields' => [
                    'contact_id' => 2,
                    'mode' => 'snooze',
                    'snooze_duration' => '1_week',
                ],
            ],
        ],
    ]);
})->name('reconnect.index');

Route::post('/checkins', function (Request $request) {
    $mode = $request->input('mode', 'checkin');
    $msg = $mode === 'snooze'
        ? 'Check-in reminder snoozed (UI preview).'
        : 'Check-in logged and cadence timer reset (UI preview).';

    return back()->with('success', $msg);
})->name('checkins.store');

Route::get('/notifications', function () {
    return view('placeholder', [
        'title' => 'Notifications',
        'subtitle' => 'All in-app alerts for upcoming dates, overdue check-ins, and follow-ups.',
        'icon' => 'bi-inbox-fill',
        'description' => 'The full Notification Center archive with read/unread filtering is coming soon.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Notifications', 'url' => null],
        ],
    ]);
})->name('notifications.index');

// Import & Export
Route::get('/data', function () {
    return view('placeholder', [
        'title' => 'Import / Export',
        'subtitle' => 'Bulk import from Google/Apple Contacts and full data export without vendor lock-in.',
        'icon' => 'bi-arrow-down-up',
        'description' => 'The full multi-step import wizard and JSON/CSV/vCard export tools are coming soon. Launch the bulk import modal below.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Import / Export', 'url' => null],
        ],
        'actions' => [
            ['label' => 'Import Contacts (.csv / .vcf)', 'modal' => '#importContactsModal', 'mode' => 'create', 'icon' => 'bi-file-earmark-arrow-up', 'variant' => 'btn-custom-primary'],
        ],
    ]);
})->name('data.index');

Route::post('/data/import', function () {
    return back()->with('success', 'Import file uploaded for preview (UI preview).');
})->name('data.import');

// Settings, Security & Backups
Route::get('/settings', function () {
    return view('placeholder', [
        'title' => 'Settings',
        'subtitle' => 'Manage your profile, 2FA security, reminders, calendar feed, and backups.',
        'icon' => 'bi-gear-fill',
        'description' => 'Account profile, Two-Factor Authentication setup, session timeouts, and encrypted backup restore controls are coming soon.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Settings', 'url' => null],
        ],
    ]);
})->name('settings.index');

// Authentication & Lock Screen
Route::view('/login', 'auth.login')->name('login');

Route::get('/lock', function () {
    return view('placeholder', [
        'title' => 'Lock Screen',
        'subtitle' => 'Quick session lock to keep your private network protected.',
        'icon' => 'bi-lock-fill',
        'description' => 'The Lock Screen and Two-Factor Authentication challenge screens are coming soon.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Lock Screen', 'url' => null],
        ],
    ]);
})->name('lock');

// Template Reference Routes (unlinked from sidebar; kept as live style guide)
Route::prefix('_reference')->name('reference.')->group(function () {
    Route::view('/tables', 'tables.basic')->name('tables');
    Route::view('/forms', 'ui.forms')->name('forms');
    Route::view('/buttons', 'ui.buttons')->name('buttons');
    Route::view('/blank', 'pages.blank')->name('blank');
    Route::view('/404', 'errors.404')->name('404');
});
