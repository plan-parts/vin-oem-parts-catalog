@extends('vin-oem-parts-catalog::layouts.catalog')

@section('content')
<div class="max-w-xl mx-auto bg-white rounded-xl border border-gray-200 p-6 text-center">
    <h1 class="text-lg font-semibold mb-2">
        @if ($error instanceof \PlanParts\VinOemCatalog\Exceptions\SessionFailedException && $error->vinNotFound())
            VIN not found in the catalog
        @else
            The catalog is not available right now
        @endif
    </h1>
    <p class="text-sm text-gray-500 mb-4">{{ $error->getMessage() }}</p>
    @if ($error->requestId())<p class="text-xs text-gray-400 mb-4">Request ID: {{ $error->requestId() }}</p>@endif
    <a href="{{ route('vin-oem-parts-catalog.index') }}" class="text-blue-600 hover:underline">← New search</a>
</div>
@endsection
