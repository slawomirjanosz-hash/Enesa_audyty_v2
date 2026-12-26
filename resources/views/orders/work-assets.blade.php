@once
@include('partials.work-indicator-style')
@push('scripts')
<script src="{{ asset('js/order-work.js') }}?v={{ filemtime(public_path('js/order-work.js')) }}" defer></script>
@endpush
@endonce
