@extends('layouts.app')

@section('title', 'Blank Page')

@section('content')
    <!-- START: Page Header Banner -->
    <div class="page-header">
      <div>
        <h1 class="page-title">Blank Page</h1>
        <p class="page-subtitle">A blank starter template page for custom extensions.</p>
      </div>
      <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
          <li class="breadcrumb-item"><a href="{{ route('dashboard') }}" class="text-decoration-none text-muted-green">Home</a></li>
          <li class="breadcrumb-item active text-main" aria-current="page">Blank Page</li>
        </ol>
      </nav>
    </div>
    <!-- END: Page Header Banner -->

    <!-- START: Blank Page Content Area -->
    <div class="card p-4 border-light shadow-sm text-center">
      <div>
        <div class="mb-4 text-lime empty-state-icon">
          <i class="bi bi-file-earmark-fill"></i>
        </div>
        <h3 class="mb-2">Your Content Starts Here</h3>
        <p class="text-muted-green mb-4">Use this blank page starter template to build custom dashboard views, tables,
          forms, or any modules required for your Spark Admin system.</p>
      </div>
    </div>
    <!-- END: Blank Page Content Area -->
@endsection
