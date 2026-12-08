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

Route::get('/search', function (Request $request) {
    return view('search.index', [
        'initialQuery' => trim((string) $request->query('q', '')),
        'initialGroup' => trim((string) $request->query('group', 'all')),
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
Route::view('/reminders', 'reminders.index')->name('reminders.index');

Route::view('/reconnect', 'reconnect.index')->name('reconnect.index');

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
Route::view('/data', 'data.index')->name('data.index');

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
