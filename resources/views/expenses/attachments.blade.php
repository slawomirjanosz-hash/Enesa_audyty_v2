@if($accounting || $invoice->owner_id === auth()->id())
<section class="exp-card" id="expense-attachments">
    <h2>Zdjęcia i pliki faktury</h2>
    @if($invoice->attachments->isNotEmpty())
        <ul class="exp-attachment-list">
        @foreach($invoice->attachments as $attachment)
            <li><a href="{{ route('expenses.attachments.show', [$invoice, $attachment->id]) }}"><i class="ti ti-paperclip" aria-hidden="true"></i> {{ $attachment->name }}</a></li>
        @endforeach
        </ul>
    @endif
    <form method="POST" enctype="multipart/form-data" action="{{ route('expenses.attachments.store', $invoice) }}" data-form-draft="false">
        @csrf
        @include('expenses.attachment-fields')
        <button class="exp-btn primary" type="submit">Dodaj pliki</button>
    </form>
</section>
@endif
