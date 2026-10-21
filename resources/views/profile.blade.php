@extends('layouts.app')
@section('title','Mein Profil')
@section('content')
<div class="form-narrow">
    <div class="page-heading"><div><h1>Ihr Profil.</h1><p>{{ auth()->user()->email }}</p></div></div>
    <form class="card" method="post" action="{{ route('profile.update') }}">
        @csrf
        @method('PUT')
        <div class="card-pad">
            <div class="field">
                <label for="profile-name">Name</label>
                <input id="profile-name" name="name" value="{{ old('name', auth()->user()->name) }}" autocomplete="name" maxlength="150" required>
            </div>
            <div class="field">
                <label for="profile-email">E-Mail-Adresse</label>
                <input id="profile-email" type="email" name="email" value="{{ old('email', auth()->user()->email) }}" autocomplete="email" maxlength="250" required aria-describedby="profile-email-help{{ $errors->has('email') ? ' profile-email-error' : '' }}" @error('email') aria-invalid="true" @enderror>
                <p class="field-help" id="profile-email-help">Diese Adresse verwenden Sie für die Anmeldung und zum Zurücksetzen Ihres Passworts.</p>
                @error('email')<p class="field-help" id="profile-email-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="divider"></div>
            <h3 class="mb">Passwort ändern</h3>
            <p class="field-help mb">Leer lassen, wenn Sie Ihr bisheriges Passwort behalten möchten.</p>
            <div class="form-grid">
                <div class="field"><label for="profile-password">Neues Passwort</label><input id="profile-password" type="password" name="password" minlength="12" autocomplete="new-password"></div>
                <div class="field"><label for="profile-password-confirmation">Neues Passwort wiederholen</label><input id="profile-password-confirmation" type="password" name="password_confirmation" minlength="12" autocomplete="new-password"></div>
            </div>
            <div class="divider"></div>
            <div class="field">
                <label for="profile-current-password">Bisheriges Passwort</label>
                <input id="profile-current-password" type="password" name="current_password" autocomplete="current-password" aria-describedby="profile-current-password-help{{ $errors->has('current_password') ? ' profile-current-password-error' : '' }}" @error('current_password') aria-invalid="true" @enderror>
                <p class="field-help" id="profile-current-password-help">Erforderlich, wenn Sie Ihre E-Mail-Adresse oder Ihr Passwort ändern.</p>
                @error('current_password')<p class="field-help" id="profile-current-password-error" role="alert">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="form-actions"><button class="btn btn-primary">Profil speichern</button></div>
    </form>
</div>
@endsection
