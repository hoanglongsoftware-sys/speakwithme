<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if(request()->is('admin'))
    <meta name="robots" content="noindex, nofollow">
    @endif
    <title>SpeakWithMe · Tiếng nói của em</title>
    @vite('resources/js/app.jsx')
</head>
<body><div id="app"></div></body>
</html>
