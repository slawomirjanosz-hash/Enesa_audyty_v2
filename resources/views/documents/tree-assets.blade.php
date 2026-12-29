@once
    @push('styles')<link rel="stylesheet" href="{{ asset('css/document-tree.css') }}?v={{ filemtime(public_path('css/document-tree.css')) }}">@endpush
    @push('scripts')<script src="{{ asset('js/document-tree.js') }}?v={{ filemtime(public_path('js/document-tree.js')) }}" defer></script>@endpush
    @push('scripts')<script src="{{ asset('js/document-move.js') }}?v={{ filemtime(public_path('js/document-move.js')) }}" defer></script>@endpush
    @push('scripts')<script src="{{ asset('js/document-selection.js') }}?v={{ filemtime(public_path('js/document-selection.js')) }}" defer></script>@endpush
@endonce
