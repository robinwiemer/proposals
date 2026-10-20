<!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>{{ $title }} · proposals</title><link rel="icon" href="{{ asset('favicon.svg') }}">@vite('resources/css/app.css')</head>
<body style="min-height:100vh;display:grid;place-items:center;padding:24px">
<main class="card card-pad" style="max-width:540px;width:100%;padding:44px">
    <a class="wordmark" href="{{ url('/') }}"><span class="brand-symbol">p</span>proposals</a>
    <p class="eyebrow muted" style="margin-top:40px">{{ $status }}</p>
    <h1 style="margin:12px 0 18px">{{ $title }}</h1>
    <p class="muted">{{ $description }}</p>
    <button class="btn btn-primary" style="margin-top:28px" onclick="if(history.length>1)history.back();else location.href='{{ url('/') }}'">Zurück</button>
</main></body></html>
