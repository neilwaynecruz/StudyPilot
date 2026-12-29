<!DOCTYPE html>
<html
    lang="en"
    data-study-timezone="{{ config('app.timezone') }}"
    data-sentry-dsn="{{ config('sentry.frontend_dsn') }}"
    data-sentry-env="{{ config('sentry.environment') ?: config('app.env') }}"
    data-sentry-release="{{ config('sentry.release') }}"
>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, interactive-widget=resizes-content">
    <meta name="theme-color" content="#EAF2EC">
    <meta name="application-name" content="StudyPilot">
    <meta name="description" content="Plan study time, track academic priorities, and organize your learning in one workspace.">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="16x16 32x32 48x48">
    <link rel="icon" type="image/svg+xml" href="{{ asset('brand/favicon.svg') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('brand/apple-touch-icon.png') }}" sizes="180x180">
    <title>StudyPilot — Smart Student Productivity System</title>
    <script nonce="{{ Vite::cspNonce() }}">
        (function () {
            try {
                var pref = localStorage.getItem('studypilot_theme') || 'system';
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                var isDark = pref === 'dark' || (pref === 'system' && prefersDark);
                var root = document.documentElement;
                root.classList.toggle('dark', isDark);
                root.classList.toggle('reduce-motion', localStorage.getItem('studypilot_reduce_motion') === '1');
                root.style.colorScheme = isDark ? 'dark' : 'light';
                var meta = document.querySelector('meta[name="theme-color"]');
                if (meta) meta.setAttribute('content', isDark ? '#0F1614' : '#EAF2EC');
            } catch (e) {}
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,600;12..96,700&family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-canvas text-fg antialiased selection:bg-accent-soft selection:text-accent">
    <div id="app"></div>
</body>
</html>
