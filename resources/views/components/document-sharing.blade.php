@props(['sharingKey'])
<details class="document-sharing" data-document-sharing="{{ $sharingKey }}">
    <summary class="document-tree-button"><i class="ti ti-share" aria-hidden="true"></i> Udostępnienie</summary>
    <div class="document-sharing-panel">{{ $slot }}</div>
</details>
