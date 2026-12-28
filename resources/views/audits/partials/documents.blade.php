<section id="aw-documents" class="aw-pane">
@include('documents.quota')
@if($documentNormalAccess ?? true)@include('documents.external-links',['owner'=>$audit,'canManageLinks'=>$canManage])@endif
@if(!($documentNormalAccess ?? true))<p class="document-folder-empty">Widzisz tylko dokumenty i katalogi udostępnione Tobie w tym audycie.</p>@endif
<x-document-tree :scope="'audit-'.$audit->id">
@if($canManage)
<x-slot:actions><x-document-new-folder :action="route('audits.document-folders.store',$audit)" :dialog-id="'audit-'.$audit->id.'-new-folder'" /></x-slot:actions>
@endif
    @php($folderChildren = $audit->documentFolders->groupBy(fn($entry) => (int)$entry->parent_id))
    @php($openFolderIds = \App\Support\DocumentTree::ancestorIds($audit->documentFolders, (int)str_replace('audit-folder-', '', (string)session('document_folder'))))
    @foreach($folderChildren->get(0,collect()) as $folder)
        @include('documents.workspace-folder',['workspaceKind'=>'audits','workspace'=>$audit,'folderCanManage'=>$canManage])
    @endforeach
    @php($rootDocuments=$audit->documents->whereNull('audit_document_folder_id'))
<x-document-folder title="Folder główny" :count="$rootDocuments->count()" :size="\App\Models\Document::formatBytes((int)$rootDocuments->sum('size'))" folder-key="root" :drop-workspace="$canManage ? 'audits-'.$audit->id : null">
@if($canManage)<div class="document-folder-tools"><x-document-upload :action="route('audits.documents.store',$audit)" folder-field="audit_document_folder_id" /></div>@endif
@include('audits.partials.document-table',['documents'=>$rootDocuments])
</x-document-folder>
</x-document-tree>
</section>
