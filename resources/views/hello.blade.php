<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Hello</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="p-10">
    <h1 class="text-3xl font-bold text-blue-600">
        Hello, {{ $name }}!
    </h1>
    <p class="mt-2">Laravel and Tailwind are working.</p>
</body>
</html>