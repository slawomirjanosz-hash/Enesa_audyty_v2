<section id="aw-documents" class="aw-pane">
@include('documents.quota')
@include('documents.external-links',['owner'=>$audit,'canManageLinks'=>$canManage])
<x-document-tree :scope="'audit-'.$audit->id">
@if($canManage)
<x-slot:actions><x-document-new-folder :action="route('audits.document-folders.store',$audit)" :dialog-id="'audit-'.$audit->id.'-new-folder'" /></x-slot:actions>
@endif
@foreach($audit->documentFolders as $folder)
<x-document-folder :title="$folder->name" :count="$folder->documents->count()" :size="\App\Models\Document::formatBytes((int)$folder->documents->sum('size'))" :folder-key="'folder-'.$folder->id" :open="session('document_folder') === 'audit-folder-'.$folder->id">
@if($canManage)<div class="document-folder-tools"><x-document-upload :action="route('audits.documents.store',$audit)" folder-field="audit_document_folder_id" :folder-id="$folder->id" :folder-name="$folder->name" /><form method="POST" action="{{route('audits.document-folders.destroy',[$audit,$folder])}}" onsubmit="return confirm('Usunąć pusty folder?')">@csrf @method('DELETE')<button class="aw-btn red" @disabled($folder->documents->isNotEmpty())>Usuń folder</button></form></div>@endif
@include('audits.partials.document-table',['documents'=>$folder->documents])
</x-document-folder>
@endforeach
@php($rootDocuments=$audit->documents->whereNull('audit_document_folder_id'))
<x-document-folder title="Dokumenty bez folderu" :count="$rootDocuments->count()" :size="\App\Models\Document::formatBytes((int)$rootDocuments->sum('size'))" folder-key="root">
@if($canManage)<div class="document-folder-tools"><x-document-upload :action="route('audits.documents.store',$audit)" folder-field="audit_document_folder_id" /></div>@endif
@include('audits.partials.document-table',['documents'=>$rootDocuments])
</x-document-folder>
</x-document-tree>
</section>
