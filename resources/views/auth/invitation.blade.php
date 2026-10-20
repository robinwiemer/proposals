@extends('layouts.auth')
@section('title','Einladung annehmen')
@section('content')
<h1>Willkommen im Team.</h1><p class="muted">Richten Sie Ihr Konto für {{ $invitation->email }} ein.</p><form method="post" action="{{ route('invitation.accept',$token) }}">@csrf<div class="field"><label>Ihr Name</label><input name="name" value="{{ old('name',$invitation->name) }}" required></div><div class="field"><label>Passwort · mindestens 12 Zeichen</label><input name="password" type="password" minlength="12" required autocomplete="new-password"></div><div class="field"><label>Passwort wiederholen</label><input name="password_confirmation" type="password" minlength="12" required autocomplete="new-password"></div><button class="btn btn-primary">Einladung annehmen<i data-lucide="arrow-right"></i></button></form>
@endsection
