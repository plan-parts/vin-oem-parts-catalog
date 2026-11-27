@extends('vin-oem-parts-catalog::layouts.catalog')

@section('title', $level['node']['name'] ?? 'Assemblies')

@section('breadcrumbs')
    <a class="crumb hover:text-blue-600 font-mono" href="{{ route('vin-oem-parts-catalog.session', [$sid, 'pick' => 1]) }}">{{ $vin }}</a>
    <a class="crumb hover:text-blue-600" href="{{ route('vin-oem-parts-catalog.tree', $sid) }}">Assemblies</a>
    @foreach ($level['path'] ?? [] as $p)
        <a class="crumb hover:text-blue-600" href="{{ route('vin-oem-parts-catalog.tree', [$sid, 'node' => $p['id']]) }}">{{ $p['name'] }}</a>
    @endforeach
@endsection

@section('content')
<div class="flex items-baseline justify-between mb-4">
    <h1 class="text-xl font-bold">{{ $level['node']['name'] ?? 'Assemblies' }}</h1>
    <a href="{{ route('vin-oem-parts-catalog.session', [$sid, 'pick' => 1]) }}" class="text-sm text-blue-600 hover:underline">Other modification</a>
</div>
<ul class="bg-white rounded-xl border border-gray-200 divide-y divide-gray-100">
    @foreach ($level['nodes'] ?? [] as $n)
        <li>
            @if (! empty($n['has_children']))
                <a href="{{ route('vin-oem-parts-catalog.tree', [$sid, 'node' => $n['id']]) }}" class="flex items-center justify-between px-4 py-2.5 hover:bg-blue-50">
                    <span>▸ {{ $n['name'] }}</span><span class="text-xs text-gray-400">{{ $n['children_count'] ?? '' }}</span>
                </a>
            @elseif (! empty($n['has_diagram']))
                <a href="{{ route('vin-oem-parts-catalog.node', [$sid, $n['id']]) }}" class="flex items-center justify-between px-4 py-2.5 hover:bg-blue-50">
                    <span><span class="{{ ! empty($n['loaded']) ? 'text-green-600' : 'text-blue-600' }}">●</span> {{ $n['name'] }}</span>
                    @if (! empty($n['loaded']))<span class="text-xs text-green-600">loaded</span>@endif
                </a>
            @else
                <span class="block px-4 py-2.5 text-gray-400">{{ $n['name'] }}</span>
            @endif
        </li>
    @endforeach
</ul>
<p class="mt-3 text-xs text-gray-400">● — assembly with a diagram; loaded ones are green.</p>
@endsection
