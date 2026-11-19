@php
    $photos = app(\App\Services\OfferContentService::class)->sectionPhotos($section);
    $content = (string) ($section['content'] ?? '');
    $content = preg_replace('/^(?:\s*<p\b[^>]*>(?:\s|&nbsp;|&#160;|<br\s*\/?>)*<\/p>)+\s*/i', '', $content);
    $hasText = trim(strip_tags($content)) !== '';
@endphp
@if($hasText || $photos)
<div class="sec-block">
    <div class="sec-content">
        @if(!$hasText && $photos)
        <div class="sec-header-with-intro">
            <h2 class="sec-lbl-text">{{ isset($heading) ? $heading($section['name']) : $section['name'] }}</h2>
            @include('offers.partials.section-photos', ['photos' => [array_shift($photos)]])
        </div>
        @else
        <h2 class="sec-lbl-text">{{ isset($heading) ? $heading($section['name']) : $section['name'] }}</h2>
        {!! $content !!}
        @endif
        @include('offers.partials.section-photos', ['photos' => $photos])
    </div>
</div>
@endif
