@props(['title', 'count' => null, 'size' => null, 'folderKey', 'open' => false, 'countLabel' => 'Pliki', 'dropWorkspace' => null, 'dropFolder' => null])
@include('documents.tree-assets')
<details class="document-folder" data-document-folder="{{ $folderKey }}" @if($open) open data-document-force-open @endif @if($dropWorkspace) data-document-drop-workspace="{{ $dropWorkspace }}" data-document-drop-folder="{{ $dropFolder }}" @endif>
    <summary><span class="document-folder-arrow" aria-hidden="true">▶</span><i class="ti ti-folder" aria-hidden="true"></i><strong>{{ $title }}</strong>
        @if($count !== null)<span class="document-folder-count">{{ $countLabel }}: {{ $count }}</span>@endif
        @if($size)<span class="document-folder-size">{{ $size }}</span>@endif
    </summary>
    <div class="document-folder-body">{{ $slot }}</div>
</details>
