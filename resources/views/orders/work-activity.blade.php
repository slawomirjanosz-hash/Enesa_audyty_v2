<div data-work-activity @if(!$activities) hidden @endif>
    @if($activities)
    <div class="order-work-indicator" role="status" aria-live="polite" aria-busy="true">
        <span class="order-work-spinner" aria-hidden="true"></span>
        <div><strong>System pracuje</strong><ul>@foreach($activities as $activity)<li>{{ $activity }}</li>@endforeach</ul><small>Wynik pojawi się automatycznie. Czas pracy AI może się różnić — dokładny procent nie jest dostępny.</small></div>
    </div>
    @endif
</div>
