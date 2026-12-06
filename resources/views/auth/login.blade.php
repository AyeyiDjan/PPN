@extends('layouts.auth')

@section('title', 'Sign In')

@section('content')
    <!-- ==========================================
         START: Authentication Container & Login Card
         ========================================== -->
    <div class="login-wrapper">
        <!-- Glowing background shapes for modern visual appearance -->
        <div class="login-bg-shape login-bg-shape-1"></div>
        <div class="login-bg-shape login-bg-shape-2"></div>

        <!-- Main centered login card -->
        <div class="login-card">

            <!-- Brand Identity -->
            <a href="{{ route('dashboard') }}" class="login-brand text-decoration-none">
                <i class="bi {{ $ppn['icon'] }}"></i>
                <span>{{ $ppn['name'] }}</span>
            </a>

            <p class="login-subtitle">Your private network. Sign in to continue.</p>

            <!-- Login Error Alert -->
            <div id="login-error" class="alert alert-danger d-none mb-3" role="alert"></div>

            <!-- Login Form -->
            <form action="/api/v1/auth/login" method="POST" id="loginForm" data-redirect-url="{{ route('dashboard') }}" autocomplete="on" class="needs-validation" novalidate>

                <!-- Email Input Group -->
                <div class="login-form-group">
                    <label for="email" class="login-form-label">Email Address</label>
                    <div class="login-input-group">
                        <i class="bi bi-envelope input-icon"></i>
                        <input type="email" id="email" name="email" class="login-input" placeholder="Enter your email address" autocomplete="username" required>
                    </div>
                </div>

                <!-- Password Input Group -->
                <div class="login-form-group">
                    <label for="password" class="login-form-label">Password</label>
                    <div class="login-input-group">
                        <i class="bi bi-shield-lock input-icon"></i>
                        <input type="password" id="password" name="password" class="login-input login-input-password" placeholder="••••••••" autocomplete="current-password" required>
                        <button type="button" class="password-toggle-btn" id="toggle-password" aria-label="Show password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <!-- Options (Remember me & Forgot Password) -->
                <div class="login-options">
                    <label class="custom-control-label">
                        <input type="checkbox" class="custom-checkbox-input" id="rememberMe" name="remember">
                        <span>Remember Me</span>
                    </label>
                    <a href="#" class="forgot-password-link">Forgot Password?</a>
                </div>

                <!-- Submit Button -->
                <button type="submit" class="btn-login" id="btn-submit">
                    <span>Sign In to Dashboard</span>
                    <i class="bi bi-arrow-right"></i>
                </button>

            </form>

            <!-- Private Access Notice -->
            <p class="login-footer-text mb-0">
                <i class="bi bi-shield-lock me-1"></i> Private single-user access only
            </p>

        </div>
    </div>
    <!-- END: Authentication Container -->
@endsection

@push('scripts')
    <!-- Custom Authentication interactions script -->
    <script src="{{ asset('assets/js/auth.js') }}?v={{ filemtime(public_path('assets/js/auth.js')) }}"></script>
@endpush
