@if(session('success'))<div class="de-card" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="de-notice" role="alert"><strong>Sprawdź dane formularza</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
