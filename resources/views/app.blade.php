<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta
            head-key="description"
            name="description"
            content="A calm, personal practice companion for tracking English conversations, corrections, and vocabulary."
        >

        {{-- Apply the saved colour scheme before paint to avoid a flash of the
             wrong theme. Kept tiny and inline so it runs as early as possible. --}}
        <script>
            (() => {
                try {
                    const stored = localStorage.getItem('appearance');
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                    const isDark = stored === 'dark' || ((!stored || stored === 'system') && prefersDark);
                    document.documentElement.classList.toggle('dark', isDark);
                    document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';
                } catch (error) {
                    // Ignore: a blocked localStorage should never break the page.
                }
            })();
        </script>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>

        @if (($page['component'] ?? null) === 'Welcome')
            @php
                $structuredData = [
                    '@context' => 'https://schema.org',
                    '@type' => 'SoftwareApplication',
                    'name' => config('app.name', 'Spoken English Companion'),
                    'applicationCategory' => 'EducationalApplication',
                    'operatingSystem' => 'Web',
                    'description' => 'Stop Learning English. Start Speaking English. Practise real-life conversations, get instant corrections, build vocabulary, and speak with confidence.',
                    'url' => url('/'),
                ];
            @endphp
            <script type="application/ld+json">{!! json_encode($structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        @endif
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
