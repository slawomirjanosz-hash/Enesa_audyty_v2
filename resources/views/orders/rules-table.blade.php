@if($ruleItems->isEmpty())
<p class="o-muted">Nie ma reguł do wyświetlenia. Dodaj regułę dla adresu klienta, którego korespondencję chcesz obsługiwać.</p>
@else
<div class="o-scroll"><table class="o-table mail-rules-table"><thead><tr>
@foreach(['client' => 'Klient', 'sender' => 'Nadawca', 'mailbox' => 'Skrzynka odbierająca', 'owner' => 'Prowadzący', 'rate' => 'Stawka netto / h', 'status' => 'Status'] as $key => $label)
    @if($key !== 'client' || !($hideClient ?? false))
        @if($serverSort ?? false)<th data-sortable="false"><a href="{{ request()->fullUrlWithQuery(['sort'=>$key, 'direction'=>request('sort','client') === $key && request('direction','asc') === 'asc' ? 'desc' : 'asc', 'page'=>1]) }}">{{ $label }} @if(request('sort','client') === $key){{ request('direction','asc') === 'asc' ? '↑' : '↓' }}@endif</a></th>@else<th>{{ $label }}</th>@endif
    @endif
@endforeach
<th data-no-sort>Akcje</th></tr></thead><tbody>
@foreach($ruleItems as $rule)
<tr>
    @unless($hideClient ?? false)<td>@if($rule->company?->archived_at){{ $rule->company->name }} <small class="o-muted">(archiwalny)</small>@else<a href="{{ route('orders.clients.show', $rule->company_id) }}">{{ $rule->company?->name ?? 'Brak klienta' }}</a>@endif</td>@endunless
    <td>{{ $rule->sender_email }}</td><td>{{ $rule->mailbox?->email }}@if(!$rule->mailbox?->enabled)<small class="o-muted" style="display:block">Odbiór wstrzymany</small>@endif</td>
    <td>{{ $rule->owner?->name ?? 'Brak prowadzącego' }}</td><td data-sort-value="{{ $rule->hourly_rate_cents }}">{{ number_format($rule->hourly_rate_cents / 100, 2, ',', ' ') }} zł</td>
    <td data-sort-value="{{ $rule->enabled ? 1 : 0 }}"><span class="mail-state {{ $rule->enabled ? 'active' : '' }}">{{ $rule->enabled ? 'Aktywna' : 'Wstrzymana' }}</span></td>
    <td><div class="mail-row-actions">
        <a class="o-btn" href="{{ route('orders.rules.edit', [$rule, 'return_to' => $returnTo ?? 'rules']) }}" aria-label="Edytuj regułę {{ $rule->sender_email }}">Edytuj</a>
        <form method="POST" action="{{ route('orders.rules.status', $rule) }}" data-no-draft>@csrf @method('PATCH')<input type="hidden" name="enabled" value="{{ $rule->enabled ? 0 : 1 }}"><input type="hidden" name="return_to" value="{{ $returnTo ?? 'rules' }}"><button class="o-btn" data-action-icons="false" aria-label="{{ $rule->enabled ? 'Wstrzymaj' : 'Włącz' }} regułę {{ $rule->sender_email }}">{{ $rule->enabled ? 'Wstrzymaj' : 'Włącz' }}</button></form>
        <form method="POST" action="{{ route('orders.rules.destroy', $rule) }}" onsubmit="return confirm('Usunąć tę regułę poczty? Zapisane wiadomości i sprawy pozostaną zachowane.');" data-no-draft>@csrf @method('DELETE')<input type="hidden" name="confirm_delete" value="1"><input type="hidden" name="return_to" value="{{ $returnTo ?? 'rules' }}"><button class="o-btn mail-delete" aria-label="Usuń regułę {{ $rule->sender_email }}">Usuń</button></form>
    </div></td>
</tr>
@endforeach
</tbody></table></div>
@endif
