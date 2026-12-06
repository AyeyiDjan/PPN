<?php

use App\Models\Contact;
use App\Services\NetworkMapService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Private Personal Network Routes
|--------------------------------------------------------------------------
*/

// Authentication & Lock Screen
Route::view('/login', 'auth.login')->middleware('guest.web')->name('login');

Route::get('/lock', function () {
    return view('placeholder', [
        'title' => 'Lock Screen',
        'subtitle' => 'Quick session lock to keep your private network protected.',
        'icon' => 'bi-lock-fill',
        'description' => 'The Lock Screen is coming soon.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Lock Screen', 'url' => null],
        ],
    ]);
})->middleware('auth.web:allow-locked')->name('lock');

Route::middleware('auth.web')->group(function () {
    // Home Feed
    Route::view('/', 'dashboard')->name('dashboard');

// Contacts & Global Search
Route::view('/contacts', 'contacts.index')->name('contacts.index');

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

// Add & Edit Contact Forms
Route::get('/contacts/create', function () {
    return redirect()->route('contacts.index')->with('open_contact_wizard', true);
})->name('contacts.create');

Route::get('/contacts/{contact}/edit', function (Contact $contact) {
    return redirect()->route('contacts.index')->with('edit_contact_id', $contact->id);
})->whereNumber('contact')->name('contacts.edit');

// Interaction Log
Route::view('/interactions', 'interactions.index')->name('interactions.index');

// Circles, Tags & Custom Fields
Route::view('/circles', 'circles.index')->name('circles.index');

Route::post('/custom-fields', function (Request $request) {
    $validated = $request->validate(['label' => ['required', 'string', 'max:100']]);

    return back()->with('success', 'Custom attribute "' . $validated['label'] . '" saved (UI preview).');
})->name('custom-fields.store');

// Relationships, Network Map & Pathfinder
Route::get('/network', function (Request $request, NetworkMapService $networkMapService) {
    return view('network.index', [
        'networkPayload' => $networkMapService->buildPayload($request->user()),
    ]);
})->name('network.index');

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
        'subtitle' => 'Bulk import from Excel, CSV, or Apple/Google vCard and export your contacts anytime without vendor lock-in.',
        'icon' => 'bi-arrow-down-up',
        'description' => 'Download a live spreadsheet template, import contacts from .xlsx/.csv/.vcf, or export your full contact directory below.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Import / Export', 'url' => null],
        ],
        'actions' => [
            ['label' => 'Import Contacts (.xlsx / .csv / .vcf)', 'modal' => '#importContactsModal', 'mode' => 'create', 'icon' => 'bi-file-earmark-arrow-up', 'variant' => 'btn-custom-primary'],
            ['label' => 'Export CSV (.csv)', 'url' => '/api/v1/contacts/export?format=csv', 'icon' => 'bi-filetype-csv', 'variant' => 'btn-custom-light'],
            ['label' => 'Export vCard (.vcf)', 'url' => '/api/v1/contacts/export?format=vcf', 'icon' => 'bi-person-vcard', 'variant' => 'btn-custom-light'],
        ],
    ]);
})->name('data.index');

Route::post('/data/import', function () {
    return back()->with('success', 'Import file uploaded for preview (UI preview).');
})->name('data.import');

    // Template Reference Routes (unlinked from sidebar; kept as live style guide)
    Route::prefix('_reference')->name('reference.')->group(function () {
        Route::view('/tables', 'tables.basic')->name('tables');
        Route::view('/forms', 'ui.forms')->name('forms');
        Route::view('/buttons', 'ui.buttons')->name('buttons');
        Route::view('/blank', 'pages.blank')->name('blank');
        Route::view('/404', 'errors.404')->name('404');
    });
});
