<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>Lesson</title>
</head>
<body>
<x-videocore::player context="lesson" :subject="$subject" title="Lesson">fallback markup</x-videocore::player>
@stack('scripts')
</body>
</html>
