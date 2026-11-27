@extends('vin-oem-parts-catalog::layouts.catalog')

@section('title', $state['vin'] ?? 'Modifications')

@section('breadcrumbs')
    <span class="crumb font-mono">{{ $state['vin'] ?? '' }}</span>
    <span class="crumb">Modification</span>
@endsection

@section('content')
@php($mods = $state['modifications'] ?? [])
<h1 class="text-xl font-bold mb-1">Choose the modification</h1>
<p class="text-sm text-gray-500 mb-5">{{ count($mods) }} {{ count($mods) === 1 ? 'modification matches' : 'modifications match' }} this VIN.</p>
<div class="grid gap-3 sm:grid-cols-2">
    @foreach ($mods as $m)
        <form action="{{ route('vin-oem-parts-catalog.modification', $sid) }}" method="POST">
            @csrf
            <input type="hidden" name="index" value="{{ $m['index'] }}">
            <button type="submit" class="w-full text-left bg-white rounded-xl border p-4 transition hover:border-blue-500 hover:shadow {{ ($state['selected_index'] ?? null) === $m['index'] ? 'border-blue-500' : 'border-gray-200' }}">
                <div class="font-semibold">{{ $m['display_name'] ?? $m['name'] }}</div>
                <dl class="mt-2 grid grid-cols-[auto,1fr] gap-x-3 gap-y-0.5 text-xs text-gray-500">
                    @foreach ($m['details'] ?? [] as $d)
                        <dt>{{ $d['label'] ?? $d['key'] }}</dt><dd class="text-gray-700">{{ $d['value'] }}</dd>
                    @endforeach
                </dl>
            </button>
        </form>
    @endforeach
</div>
@endsection
