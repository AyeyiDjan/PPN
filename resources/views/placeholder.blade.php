@extends('layouts.app')

@section('title', $title)

@section('content')
    @include('partials.page-header', [
        'title' => $title,
        'subtitle' => $subtitle ?? null,
        'breadcrumbs' => $breadcrumbs ?? [],
    ])

    @include('partials.empty-state', [
        'icon' => $icon ?? 'bi-inbox',
        'title' => $title,
        'description' => $description ?? 'This section is coming soon.',
        'actions' => $actions ?? [],
        'actionLabel' => 'Back to Home',
        'actionUrl' => route('dashboard'),
        'actionIcon' => 'bi-house',
    ])
@endsection
