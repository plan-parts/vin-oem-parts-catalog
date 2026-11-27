@extends('vin-oem-parts-catalog::layouts.catalog')

@push('head')
    <meta http-equiv="refresh" content="1">
@endpush

@section('content')
<div class="max-w-xl mx-auto text-center py-12">
    <div class="mx-auto mb-4 h-8 w-8 animate-spin rounded-full border-4 border-blue-200 border-t-blue-600"></div>
    <p class="text-lg font-medium">{{ $message }}</p>
    <p class="text-sm text-gray-400 mt-2">The page refreshes by itself.</p>
</div>
@endsection
