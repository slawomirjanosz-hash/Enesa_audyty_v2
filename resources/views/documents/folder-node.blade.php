<x-document-folder :title="$node['title']" :count="$node['fileCount']" :size="\App\Models\Document::formatBytes($node['bytes'])" :folder-key="$treeKey.'-'.$group['key'].'-'.$node['key']" :open="$openFolders ?? false">
    @foreach($node['children'] as $childNode)
        @include('documents.folder-node',['node'=>$childNode])
    @endforeach
    @if($node['documents']->isNotEmpty())
        @include('documents.file-table',['documents'=>$node['documents'],'serverSort'=>$serverSort ?? false])
    @endif
</x-document-folder>
