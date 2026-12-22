@php
    $attachableDocuments = \App\Modules\DocumentEngine\Models\GeneratedDocument::where('subject_type','legal-order')->where('subject_id',$order->id)->with('versions')->get();
@endphp
@if($attachableDocuments->contains(fn($doc) => $doc->versions->first()?->isApproved()))
<fieldset><legend>Dołącz zatwierdzony dokument PDF</legend>
@foreach($attachableDocuments as $attachable)
@php($attachment = $attachable->versions->first())
@if($attachment?->isApproved())
<label class="o-check"><input type="checkbox" name="document_versions[]" value="{{ $attachment->id }}"> {{ $attachable->title }} · wersja {{ $attachment->number }}</label>
@endif
@endforeach
<p class="o-muted">Wysyłka obejmie wyłącznie zaznaczone, zatwierdzone wersje.</p>
</fieldset>
@endif
