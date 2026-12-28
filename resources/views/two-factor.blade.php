@extends('layouts.app')

@section('content')
<h1 class="h3 mb-1">Two-factor sign-in</h1>
<p class="text-muted" style="max-width: 40rem;">
    With two-factor sign-in on, after you open your sign-in link this site asks for a 6-digit code from an
    authenticator app on your phone (Google Authenticator, Microsoft Authenticator, 1Password, Authy…).
    Someone who gets into your email still can't sign in.
</p>

@if($recoveryCodes)
    <div class="alert alert-warning" style="max-width: 40rem;">
        <h2 class="h5">Your recovery codes</h2>
        <p>Each one signs you in once if you don't have your phone. Write them down or print this page and keep them somewhere safe.
            <strong>They are shown only now.</strong></p>
        <ul class="list-unstyled row row-cols-2 g-2 font-monospace mb-0">
            @foreach($recoveryCodes as $code)
                <li class="col"><span class="d-block bg-white border rounded px-2 py-1">{{ $code }}</span></li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card" style="max-width: 40rem;">
    <div class="card-body">
@if($enabled)
        <p><strong class="text-success">On.</strong>
            You have {{ $recoveryLeft }} unused recovery {{ $recoveryLeft === 1 ? 'code' : 'codes' }}.</p>
        @if($required)
            <p class="text-muted mb-0">It is needed for your account, so it can't be turned off. Lost your phone? Ask an administrator to reset it.</p>
        @else
            <form method="POST" action="{{ route('two-factor.settings.disable') }}">
                @csrf
                <label for="disable_code" class="form-label">To turn it off, type a code from your app</label>
                <div class="input-group" style="max-width: 22rem;">
                    <input id="disable_code" name="code" autocomplete="one-time-code" class="form-control font-monospace @error('code') is-invalid @enderror">
                    <button type="submit" class="btn btn-outline-danger">Turn off</button>
                </div>
            </form>
        @endif
@elseif($secret)
        <h2 class="h5">Set it up</h2>
        <ol>
            <li>In your authenticator app, add an account and scan this QR code.</li>
            <li>Type the 6-digit code the app shows, then press <strong>Turn on</strong>.</li>
        </ol>
        {{-- Drawn in the page by the bundled qrcode package (resources/js/two-factor-qr.js):
             the secret never goes to a QR service. --}}
        <div class="mb-2" style="width: 12rem; height: 12rem;" data-qr="{{ $otpauth }}"></div>
        <p class="small text-muted">Can't scan? Enter this key in the app instead:
            <span class="font-monospace text-body user-select-all">{{ trim(chunk_split($secret, 4, ' ')) }}</span></p>
        <form method="POST" action="{{ route('two-factor.settings.confirm') }}">
            @csrf
            <label for="confirm_code" class="form-label">Code from the app</label>
            <div class="input-group" style="max-width: 22rem;">
                <input id="confirm_code" name="code" autocomplete="one-time-code" autofocus class="form-control font-monospace @error('code') is-invalid @enderror">
                <button type="submit" class="btn btn-primary">Turn on</button>
            </div>
        </form>
@else
        <p><strong>Off.</strong> @if($required) It is needed for your account: set it up to continue. @endif</p>
        <form method="POST" action="{{ route('two-factor.settings.setup') }}">
            @csrf
            <button type="submit" class="btn btn-primary">Set up</button>
        </form>
@endif
    </div>
</div>
@endsection
