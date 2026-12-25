{{--
    The shared footer of the three school apps (student-registration,
    student-attendance, tea-roster): the same file in each, so they end the
    page identically. It sits at the bottom of the window even on a short
    page: the layout's <body> is a full-height flex column and this is mt-auto.

    Optional: $owner (defaults to the app name), $contactEmail.
--}}
<footer class="site-footer mt-auto border-top bg-body-tertiary">
    <div class="container py-3 d-flex flex-column flex-md-row align-items-center justify-content-between gap-2 small text-body-secondary">
        <div class="text-center text-md-start">
            &copy; {{ date('Y') }} {{ $owner ?? config('app.name') }}
            @if (! empty($contactEmail))
                <span class="d-block d-sm-inline">
                    <span class="d-none d-sm-inline">&middot;</span>
                    Questions? <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>
                </span>
            @endif
        </div>
        <a href="https://codiphisolutions.com.au/" target="_blank" rel="noopener"
           class="d-inline-flex align-items-center gap-2 text-body-secondary text-decoration-none">
            <span>Developed and supported by</span>
            <img src="{{ asset('images/codiphi-logo.png') }}" alt="CodiPhi Solutions" width="110" height="32">
        </a>
    </div>
</footer>
