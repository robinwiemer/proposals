@extends('layouts.auth')
@section('title','Neues Passwort')
@section('content')
<h1>Ihr neues Passwort.</h1><p class="muted">Verwenden Sie mindestens zwölf Zeichen.</p><form method="post" action="{{ route('password.update') }}">@csrf<input type="hidden" name="token" value="{{ $request->route('token') }}"><div class="field"><label>E-Mail-Adresse</label><input name="email" type="email" value="{{ old('email',$request->email) }}" required></div><div class="field"><label>Neues Passwort</label><input name="password" type="password" minlength="12" required autocomplete="new-password"></div><div class="field"><label>Passwort wiederholen</label><input name="password_confirmation" type="password" minlength="12" required autocomplete="new-password"></div><button class="btn btn-primary">Passwort speichern</button></form>
@endsection
