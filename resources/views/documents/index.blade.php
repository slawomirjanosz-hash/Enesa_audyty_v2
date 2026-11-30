@extends('layouts.app')
@section('page-title', 'Wszystkie dokumenty')
@push('styles')
<style>.documents-total-size{display:inline-flex;align-items:center;margin-left:8px;padding:4px 10px;border-radius:999px;background:#edf4ef;color:#285740;font:700 12px 'Manrope',sans-serif;vertical-align:middle}</style>
@endpush
@section('content')
@include('documents.quota')
@include('settings.users.security')
@include('partials.header-search-styles')
<div class="app-search-header">
    <h1><i class="ti ti-folder" style="margin-right:8px;"></i>Wszystkie dokumenty <span class="documents-total-size">{{ $totalSize }}</span></h1>
    <div class="app-search-toolbar">@include('partials.list-search', ['serverSearch' => true, 'searchPlaceholder' => 'Szukaj we wszystkich dokumentach…'])</div>
</div>
@if(session('success'))<p role="status">{{ session('success') }}</p>@endif
@if($documents->isEmpty())
    <div class="document-folder-empty">Brak dokumentów w systemie.</div>
@else
<x-document-tree scope="global-documents">
    @foreach($documents as $companyName => $companyDocs)
    <x-document-folder :title="$companyName" :count="$companyDocs->count()" :size="$folderSizes->get($companyName)" :folder-key="'company-'.($companyDocs->first()->company_id ?? 'none')" :open="$search !== ''">
        @include('documents.grouped-tree',['treeDocuments'=>$companyDocs,'treeKey'=>'company-'.($companyDocs->first()->company_id ?? 'none'),'serverSort'=>true,'openFolders'=>$search !== ''])
    </x-document-folder>
    @endforeach
</x-document-tree>
@endif
<p>Wyświetlono {{ $documentPage->firstItem() ?? 0 }}–{{ $documentPage->lastItem() ?? 0 }} z {{ $documentPage->total() }} dokumentów. Drzewo obejmuje pliki z bieżącej strony wyników. Rozmiary katalogów firm obejmują wszystkie ich dokumenty.</p>
{{ $documentPage->links() }}
@endsection
