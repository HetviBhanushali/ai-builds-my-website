<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title')</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f9fafb; color: #1f2937; margin: 0;
               min-height: 100vh; display: flex; align-items: center; justify-content: center; }
        .box { text-align: center; padding: 2rem; max-width: 32rem; }
        .code { font-size: 4rem; font-weight: 700; color: #9ca3af; margin: 0; }
        h1 { margin: 0.5rem 0; }
        a { color: #2563eb; }
    </style>
</head>
<body>
    <div class="box">
        <p class="code">@yield('code')</p>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <p><a href="{{ url('/') }}">Go to the home page</a></p>
    </div>
</body>
</html>