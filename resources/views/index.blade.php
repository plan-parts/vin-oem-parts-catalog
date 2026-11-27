@extends('vin-oem-parts-catalog::layouts.catalog')

@section('content')
<div class="max-w-xl mx-auto text-center">
    <h1 class="text-2xl font-bold mb-2">Original parts by VIN</h1>
    <p class="text-gray-500 mb-6">Enter the VIN: choose the modification, open the assembly and get its exploded diagram with OEM part numbers.</p>
    <form action="{{ route('vin-oem-parts-catalog.start') }}" method="POST" class="flex gap-2 justify-center">
        @csrf
        <input type="text" name="vin" value="{{ old('vin') }}" maxlength="20" placeholder="e.g. {{ $example }}" autofocus
               class="flex-1 max-w-sm border border-gray-300 rounded-lg px-4 py-2 uppercase focus:ring-2 focus:ring-blue-500 outline-none">
        <button type="submit" class="bg-blue-600 text-white font-semibold px-5 py-2 rounded-lg hover:bg-blue-700 transition">Search</button>
    </form>
    <form action="{{ route('vin-oem-parts-catalog.start') }}" method="POST" class="mt-4 text-sm text-gray-500">
        @csrf
        <input type="hidden" name="vin" value="{{ $example }}">
        Example: <button type="submit" class="text-blue-600 hover:underline font-mono">{{ $example }}</button> · Toyota Prius
    </form>
</div>
@endsection
