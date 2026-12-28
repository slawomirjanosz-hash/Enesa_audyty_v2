@php($childFolders = $folderChildren->get($folder->id, collect()))
<x-document-folder :title="$folder->name" :count="$folder->documents->count()" :size="\App\Models\Document::formatBytes((int)$folder->documents->sum('size'))" :folder-key="'folder-'.$folder->id" :open="in_array($folder->id,$openFolderIds,true)" :drop-workspace="$folderCanManage ? $workspaceKind.'-'.$workspace->id : null" :drop-folder="$folder->id">
    @if($folderCanManage)
    <div class="document-folder-tools">
        <x-document-upload :action="route($workspaceKind.'.documents.store',$workspace)" :folder-field="$workspaceKind === 'projects' ? 'project_document_folder_id' : 'audit_document_folder_id'" :folder-id="$folder->id" :folder-name="$folder->name" />
        <x-document-new-folder :action="route($workspaceKind.'.document-folders.store',$workspace)" :dialog-id="$workspaceKind.'-'.$workspace->id.'-new-folder-'.$folder->id" :parent-id="$folder->id" />
        @if($workspaceKind === 'projects' && app(\App\Services\WorkspaceDocumentSharing::class)->hasSharingPermission(auth()->user()))@include('projects.partials.document-sharing')@endif
        <form method="POST" action="{{route($workspaceKind.'.document-folders.destroy',[$workspace,$folder])}}" onsubmit="return confirm('Usunąć pusty katalog i jego linki?')">@csrf @method('DELETE')<button class="document-file-action danger" @disabled($folder->documents->isNotEmpty() || $childFolders->isNotEmpty()) title="{{($folder->documents->isNotEmpty() || $childFolders->isNotEmpty()) ? 'Najpierw usuń pliki i podkatalogi' : 'Usuń katalog'}}" aria-label="Usuń katalog: {{$folder->name}}"><i class="ti ti-trash" aria-hidden="true"></i></button></form>
    </div>
    @endif
    @unless($clientView ?? false)<div class="document-folder-tools">@include('documents.user-sharing',['sharingResource'=>$folder,'sharingWorkspace'=>$workspace])</div>@endunless
    @foreach($childFolders as $child)
        @include('documents.workspace-folder',['folder'=>$child])
    @endforeach
    @if($folder->documents->isNotEmpty())
        @include($workspaceKind === 'projects' ? 'projects.partials.document-table' : 'audits.partials.document-table',['documents'=>$folder->documents,'fallbackUploader'=>'Uczestnik zewnętrzny','canEdit'=>$folderCanManage])
    @elseif($childFolders->isEmpty())<div class="document-folder-empty">Katalog jest pusty.</div>@endif
</x-document-folder>
