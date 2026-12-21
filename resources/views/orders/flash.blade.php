@if(session('success'))<div class="o-notice" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="o-notice o-error" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
