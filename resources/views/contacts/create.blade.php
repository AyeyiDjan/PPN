@extends('layouts.app')

@section('title', 'New Contact')

@section('content')
    @php
        $wizardActionHtml = '<button type="button" class="btn-custom btn-custom-primary" data-open-modal="#contactWizardModal" data-mode="create">'
            . '<i class="bi bi-magic"></i> Open Guided Wizard</button>';
    @endphp

    @include('partials.page-header', [
        'title' => 'New Contact',
        'subtitle' => 'Add a new person to your private network with full profile details.',
        'breadcrumbs' => [
            ['label' => 'Home', 'url' => route('dashboard')],
            ['label' => 'Contacts', 'url' => route('contacts.index')],
            ['label' => 'New Contact', 'url' => null],
        ],
        'actionHtml' => $wizardActionHtml,
    ])

    @include('contacts.partials.form', [
        'isEdit' => false,
        'contact' => [],
        'circlesList' => $circlesList ?? [],
        'tagsList' => $tagsList ?? [],
        'formAction' => '/api/v1/contacts',
        'formMethod' => 'POST',
    ])
@endsection
