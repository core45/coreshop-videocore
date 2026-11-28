<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>Admin</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
</head>
<body>
@yield('content')
@stack('scripts')
</body>
</html>
