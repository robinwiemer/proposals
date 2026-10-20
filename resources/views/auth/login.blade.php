@extends('layouts.auth')
@section('title','Anmelden')
@section('content')
<h1>Schön, dass Sie da sind.</h1><p class="muted">Melden Sie sich in Ihrem Arbeitsbereich an.</p>
<form method="post" action="{{ route('login') }}">@csrf
<div class="field"><label for="email">E-Mail-Adresse</label><input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></div>
<div class="field"><div class="row between"><label for="password">Passwort</label><a href="{{ route('password.request') }}" class="btn-link" style="font-size:10px;margin-bottom:7px">Vergessen?</a></div><input type="password" id="password" name="password" required autocomplete="current-password"></div>
<label class="row small muted"><input type="checkbox" name="remember" value="1">Angemeldet bleiben</label>
<button class="btn btn-primary">Anmelden<i data-lucide="arrow-right"></i></button></form>
@endsection
