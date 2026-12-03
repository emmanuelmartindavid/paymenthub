@extends('operations.layout')
@section('content')
<section class="login panel">
    <p class="eyebrow">SECURE WORKSPACE</p>
    <h1>Operations access</h1>
    <p class="muted">Enter your locally configured sandbox token to inspect synthetic payments and reconciliation evidence.</p>
    @if (!$configured)
        <p role="status" class="notice">Access disabled. Configure PAYMENTHUB_API_TOKEN with at least 32 characters.</p>
    @else
        <form method="post" action="{{ route('operations.login') }}">
            @csrf
            <label for="token">Sandbox access token</label>
            <input id="token" type="password" name="password" required maxlength="512" autocomplete="current-password">
            @error('password')<p role="alert" class="notice">{{ $message }}</p>@enderror
            <button type="submit">Open workspace</button>
        </form>
    @endif
</section>
@endsection
