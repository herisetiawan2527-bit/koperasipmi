<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#d3101f">
    <title>@yield('judul', 'Beranda') - {{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
@yield('kerangka')
<div class="roti" id="roti" role="status" data-pesan="{{ session('pesan') ?? session('galat') }}"></div>
</body>
</html>
