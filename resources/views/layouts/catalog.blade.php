<!DOCTYPE html>
<html lang="{{ config('vin-oem-parts-catalog.lang', 'en') }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @stack('head')
    <title>@yield('title', 'OEM Parts Catalog by VIN') — plan.parts</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .pp-gradient { background: linear-gradient(135deg, #1e3a5f 0%, #2563eb 100%); }
        .crumb + .crumb::before { content: '/'; margin: 0 6px; color: #94a3b8; }
        .hotspot { position: absolute; border: 2px solid transparent; border-radius: 3px; cursor: pointer; }
        .hotspot:hover, .hotspot.on { border-color: #dc2626; background: rgba(220, 38, 38, .12); }
        tr.on { background: #fef2f2; }
    </style>
</head>
<body class="bg-gray-50 min-h-screen font-sans text-gray-800">

<div class="pp-gradient text-white shadow-lg">
    <div class="max-w-6xl mx-auto px-4 py-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-4">
            <a href="{{ route('vin-oem-parts-catalog.index') }}" class="text-xl font-bold tracking-tight hover:text-blue-200 transition">OEM Parts Catalog</a>
            <span class="text-blue-300 text-sm hidden sm:block">powered by <a href="https://plan.parts" target="_blank" class="underline text-white">plan.parts</a></span>
        </div>
        <form action="{{ route('vin-oem-parts-catalog.start') }}" method="POST" class="flex gap-2">
            @csrf
            <input type="text" name="vin" value="{{ old('vin') }}" maxlength="20" placeholder="VIN, 17 characters"
                   class="w-48 sm:w-64 border-0 rounded-lg px-3 py-1.5 text-sm text-gray-800 uppercase focus:ring-2 focus:ring-white outline-none">
            <button type="submit" class="bg-white text-blue-700 font-semibold px-3 py-1.5 rounded-lg text-sm hover:bg-blue-50 transition">Search</button>
        </form>
    </div>
</div>

@hasSection('breadcrumbs')
<div class="bg-white border-b border-gray-100">
    <div class="max-w-6xl mx-auto px-4 py-2 text-sm text-gray-500 flex flex-wrap items-center">
        @yield('breadcrumbs')
    </div>
</div>
@endif

<div class="max-w-6xl mx-auto px-4 py-8">
    @if ($errors->any())
        <div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
    @endif
    @yield('content')
</div>

<div class="text-center text-xs text-gray-400 pb-6 space-y-1">
    <p>Powered by <a href="https://plan.parts" target="_blank" class="text-blue-500 hover:underline font-medium">plan.parts</a> OEM catalog API</p>
    <p>Assembly and part names are machine-translated from the catalog.</p>
</div>
@stack('scripts')
</body>
</html>
