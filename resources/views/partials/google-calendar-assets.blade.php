@once
@push('styles')<link rel="stylesheet" href="{{asset('css/google-calendar-tasks.css')}}?v={{filemtime(public_path('css/google-calendar-tasks.css'))}}">@endpush
@push('scripts')<script src="{{asset('js/google-calendar-tasks.js')}}?v={{filemtime(public_path('js/google-calendar-tasks.js'))}}" defer></script>@endpush
@endonce
