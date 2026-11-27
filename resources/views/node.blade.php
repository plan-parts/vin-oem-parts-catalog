@extends('vin-oem-parts-catalog::layouts.catalog')

@section('title', $node['name'] ?? 'Assembly')

@section('breadcrumbs')
    <a class="crumb hover:text-blue-600 font-mono" href="{{ route('vin-oem-parts-catalog.session', [$sid, 'pick' => 1]) }}">{{ $vin }}</a>
    <a class="crumb hover:text-blue-600" href="{{ route('vin-oem-parts-catalog.tree', $sid) }}">Assemblies</a>
    @foreach (array_slice($path, 0, -1) as $p)
        <a class="crumb hover:text-blue-600" href="{{ route('vin-oem-parts-catalog.tree', [$sid, 'node' => $p['id']]) }}">{{ $p['name'] }}</a>
    @endforeach
    <span class="crumb text-gray-700">{{ $node['name'] ?? '' }}</span>
@endsection

@section('content')
@if (! $results)
    <div class="bg-white rounded-xl border border-gray-200 p-6 text-center">
        <h1 class="text-xl font-bold mb-2">{{ $node['name'] ?? '' }}</h1>
        @if ($failed)
            <p class="text-sm text-red-600 mb-4">The diagram could not be loaded this time (no tokens were charged). Please try again.</p>
        @else
            <p class="text-sm text-gray-500 mb-4">Load the exploded diagram and the OEM part numbers of this assembly.</p>
        @endif
        <form action="{{ route('vin-oem-parts-catalog.load', [$sid, $node['id']]) }}" method="POST">
            @csrf
            <button type="submit" class="bg-blue-600 text-white font-semibold px-5 py-2 rounded-lg hover:bg-blue-700 transition">Load diagram</button>
        </form>
    </div>
@else
    <h1 class="text-xl font-bold mb-4">{{ $results['name'] ?? $node['name'] }}</h1>
    @foreach ($results['groups'] ?? [] as $gi => $g)
        <section class="bg-white rounded-xl border border-gray-200 p-4 mb-6" data-group="{{ $gi }}">
            <div class="flex items-baseline justify-between mb-3">
                <h2 class="font-semibold"><span class="text-gray-400 font-mono mr-2">{{ $g['code'] ?? '' }}</span>{{ $g['name'] ?? '' }}</h2>
                <span class="text-xs text-gray-400">{{ count($g['parts'] ?? []) }} parts
                    @if (! empty($g['image_url'])) · <a href="{{ $g['image_url'] }}" target="_blank" class="text-blue-600 hover:underline">full size ↗</a>@endif
                </span>
            </div>
            <div class="grid gap-4 lg:grid-cols-[3fr,2fr]">
                @if (! empty($g['image_url']))
                    <div class="relative self-start" data-diagram>
                        <img src="{{ $g['image_url'] }}" alt="{{ $g['name'] ?? '' }}" class="w-full h-auto border rounded" loading="lazy">
                        @foreach ($g['parts'] ?? [] as $pi => $p)
                            @foreach ($p['areas'] ?? [] as $a)
                                <span class="hotspot" data-part="{{ $pi }}" data-box="{{ $a['x1'] }},{{ $a['y1'] }},{{ $a['x2'] }},{{ $a['y2'] }}" title="{{ $p['pos'] }} · {{ $p['article'] }}"></span>
                            @endforeach
                        @endforeach
                    </div>
                @endif
                <div class="overflow-auto max-h-[70vh]">
                    <table class="w-full text-sm">
                        <thead class="text-left text-xs text-gray-500 sticky top-0 bg-white">
                            <tr><th class="py-1 pr-2">Pos.</th><th class="py-1 pr-2">OEM number</th><th class="py-1">Name</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($g['parts'] ?? [] as $pi => $p)
                                <tr data-part="{{ $pi }}" class="cursor-pointer hover:bg-gray-50">
                                    <td class="py-1.5 pr-2 font-mono text-xs">{{ $p['pos'] ?? '' }}</td>
                                    <td class="py-1.5 pr-2 font-mono">{{ $p['article'] ?? '' }}</td>
                                    <td class="py-1.5">{{ $p['name'] ?? '' }}
                                        @if (! empty($p['note']))<div class="text-xs text-gray-400">{{ $p['note'] }}</div>@endif
                                        @if (! empty($p['qty']))<div class="text-xs text-gray-400">Qty: {{ $p['qty'] }}</div>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endforeach
    @push('scripts')
    <script>
    // hotspot boxes are pixel boxes on the full-size image: scale them to the shown size
    document.querySelectorAll('[data-group]').forEach(function (sec) {
        var img = sec.querySelector('[data-diagram] img');
        function place() {
            if (!img || !img.naturalWidth) return;
            var k = img.clientWidth / img.naturalWidth;
            sec.querySelectorAll('.hotspot').forEach(function (h) {
                var b = h.dataset.box.split(',').map(Number);
                h.style.left = b[0] * k + 'px'; h.style.top = b[1] * k + 'px';
                h.style.width = (b[2] - b[0]) * k + 'px'; h.style.height = (b[3] - b[1]) * k + 'px';
            });
        }
        function mark(i) {
            sec.querySelectorAll('[data-part]').forEach(function (el) { el.classList.toggle('on', el.dataset.part === i); });
            var row = sec.querySelector('tr[data-part="' + i + '"]');
            if (row) row.scrollIntoView({ block: 'nearest' });
        }
        if (img) { img.complete ? place() : img.addEventListener('load', place); window.addEventListener('resize', place); }
        sec.querySelectorAll('[data-part]').forEach(function (el) { el.addEventListener('click', function () { mark(el.dataset.part); }); });
    });
    </script>
    @endpush
@endif
@endsection
