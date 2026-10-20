@extends('layouts.auth')
@section('title','Passwort zurücksetzen')
@section('content')
<h1>Ein neuer Zugang.</h1><p class="muted">Wir senden Ihnen einen Link zum Zurücksetzen Ihres Passworts.</p><form method="post" action="{{ route('password.email') }}">@csrf<div class="field"><label for="email">E-Mail-Adresse</label><input id="email" name="email" type="email" required value="{{ old('email') }}"></div><button class="btn btn-primary">Link anfordern</button></form><a class="btn-link" style="display:flex;justify-content:center;margin-top:20px" href="{{ route('login') }}">Zurück zur Anmeldung</a>
@endsection
