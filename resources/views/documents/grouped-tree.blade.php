@foreach(\App\Support\DocumentTree::groups($treeDocuments) as $group)
<x-document-folder :title="$group['title']" :count="$group['documents']->count()" :size="\App\Models\Document::formatBytes((int)$group['documents']->sum('size'))" :folder-key="$treeKey.'-'.$group['key']" :open="$openFolders ?? false">
    @if($group['folders']->count()===1 && $group['folders']->has('root'))
        @include('documents.file-table',['documents'=>$group['documents'],'serverSort'=>$serverSort ?? false])
    @else
        @foreach($group['folders'] as $folder)
        <x-document-folder :title="$folder['title']" :count="$folder['documents']->count()" :size="\App\Models\Document::formatBytes((int)$folder['documents']->sum('size'))" :folder-key="$treeKey.'-'.$group['key'].'-'.$folder['key']" :open="$openFolders ?? false">
            @include('documents.file-table',['documents'=>$folder['documents'],'serverSort'=>$serverSort ?? false])
        </x-document-folder>
        @endforeach
    @endif
</x-document-folder>
@endforeach
