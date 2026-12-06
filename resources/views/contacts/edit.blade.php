@extends('layouts.app')

@section('title', 'Edit Contact')

@section('content')
    @include('partials.page-header', [
        'title' => 'Edit Contact',
        'subtitle' => 'Updating profile details for ' . ($contact['full_name'] ?? 'Contact') . '.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Contacts', 'url' => route('contacts.index')],
            ['label' => $contact['full_name'] ?? 'Edit Contact', 'url' => null],
        ],
    ])

    @include('contacts.partials.form', [
        'isEdit' => true,
        'contact' => $contact,
        'circlesList' => $circlesList ?? [],
        'tagsList' => $tagsList ?? [],
        'formAction' => '/api/v1/contacts/' . ($contact['id'] ?? ''),
        'formMethod' => 'PUT',
    ])
@endsection
