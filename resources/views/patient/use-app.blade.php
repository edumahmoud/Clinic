<div class="auth">
    <div class="auth-form">
        <div class="auth-card">
            <h1>{{ __('app.patient_app.title') }}</h1>
            <p class="sub">{{ __('app.patient_app.hint') }}</p>
            <a class="btn" href="{{ config('clinic.app_download_url', '#') }}">
                {{ __('app.patient_app.download') }}
            </a>
            <p class="auth-foot">{{ \App\Support\CurrentClinic::displayName() }}</p>
        </div>
    </div>
</div>
