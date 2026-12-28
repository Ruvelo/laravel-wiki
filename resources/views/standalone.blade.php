<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('wiki.name') }}</title>
    @include('wiki::partials.styles', ['embedded' => false])
    @stack('wiki-head')
</head>
<body class="ruvelo-wiki">
    @include('wiki::partials.chrome')
</body>
</html>
