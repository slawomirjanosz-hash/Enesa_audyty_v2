<!DOCTYPE html>
<html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><title>{{ $survey->submitted_at ? 'Odpowiedzi zapisane' : $survey->title }}</title><link rel="icon" href="data:,"><style>
*{box-sizing:border-box}body{margin:0;background:#f4f1ea;color:#1e293b;font:16px -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;line-height:1.6}.card{max-width:760px;margin:36px auto;padding:32px;background:#fff;border:1px solid #e5e1d8;border-radius:20px}h1{font-size:27px;line-height:1.3}label{display:block;font-weight:650;margin-top:24px}input,textarea,select{display:block;width:100%;padding:12px;margin:8px 0;border:1px solid #cbd5e1;border-radius:10px;font:inherit;background:#fff;color:inherit}input:focus,textarea:focus,select:focus{outline:2px solid #0f766e;outline-offset:2px}small,.hint{color:#64748b;font-size:14px}.body{white-space:pre-wrap;overflow-wrap:anywhere}button{padding:14px 22px;background:#1e293b;color:#fff;border:0;border-radius:10px;font:inherit;font-weight:650;margin-top:24px;cursor:pointer}.error{background:#fff1f2;color:#991b1b;padding:15px;border-radius:10px}@media(max-width:600px){.card{margin:12px;padding:22px}h1{font-size:23px}}
</style></head><body><main class="card"><p class="hint">{{ $brand }}</p>
@if($survey->submitted_at)
    <h1>Dziękujemy. Odpowiedzi zostały zapisane.</h1><p>Przekazaliśmy je zespołowi prowadzącemu sprawę. Możesz zamknąć tę stronę.</p>
@else
    <h1>{{ $survey->title }}</h1><p class="body">{{ $survey->intro }}</p><p class="hint">Pytania oznaczone * wymagają odpowiedzi. Formularz można wysłać jeden raz.</p>
    @if($errors->any())<div class="error" role="alert"><strong>Sprawdź formularz:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ route('orders.survey.submit', ['token' => $token]) }}" autocomplete="off">@csrf
        <label for="respondent">Imię i nazwisko lub nazwa osoby odpowiadającej *<input id="respondent" name="respondent_name" value="{{ old('respondent_name') }}" required maxlength="255" autocomplete="name"></label>
        @foreach($survey->questions as $q)
            <label for="{{ $q['id'] }}">{{ $loop->iteration }}. {{ $q['label'] }} {{ $q['required'] ? '*' : '' }}</label>
            @if($q['help'])<p class="hint" id="help-{{ $q['id'] }}">{{ $q['help'] }}</p>@endif
            @if($q['type'] === 'long')<textarea id="{{ $q['id'] }}" name="answers[{{ $q['id'] }}]" rows="4" maxlength="10000" @required($q['required']) aria-describedby="help-{{ $q['id'] }}">{{ old('answers.'.$q['id']) }}</textarea>
            @elseif($q['type'] === 'choice')<select id="{{ $q['id'] }}" name="answers[{{ $q['id'] }}]" @required($q['required'])><option value="">Wybierz odpowiedź</option>@foreach($q['options'] as $option)<option value="{{ $option }}" @selected(old('answers.'.$q['id']) === $option)>{{ $option }}</option>@endforeach</select>
            @else<input id="{{ $q['id'] }}" name="answers[{{ $q['id'] }}]" type="{{ ['date'=>'date','number'=>'number'][$q['type']] ?? 'text' }}" value="{{ old('answers.'.$q['id']) }}" @required($q['required']) @if($q['type'] === 'number') step="any" min="-1000000000" max="1000000000" @else maxlength="500" @endif>
            @endif
        @endforeach
        <p class="hint">Odpowiedzi trafią do zespołu prowadzącego sprawę i, jeśli włączono tę funkcję, zostaną przeanalizowane przy pomocy AI.</p>
        <button type="submit">Wyślij odpowiedzi</button>
    </form>
@endif
</main></body></html>
