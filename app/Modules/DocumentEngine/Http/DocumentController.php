<?php

namespace App\Modules\DocumentEngine\Http;

use App\Http\Controllers\Controller;
use App\Modules\DocumentEngine\Models\DocumentTemplate;
use App\Modules\DocumentEngine\Models\DocumentTemplateVersion;
use App\Modules\DocumentEngine\Models\GeneratedDocument;
use App\Modules\DocumentEngine\Models\GeneratedDocumentVersion;
use App\Modules\DocumentEngine\Services\DocumentEngine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class DocumentController extends Controller
{
    private function subject(Request $request): GeneratedDocument
    {
        $data = $request->validate(['subject_type' => 'required|string|max:80', 'subject_id' => 'required|integer|min:1']);
        $document = new GeneratedDocument($data);
        Gate::authorize('generated-documents.manage', $document);

        return $document;
    }

    public function create(Request $request)
    {
        $subject = $this->subject($request);
        $templates = DocumentTemplate::where('active', true)->with('versions')->orderBy('name')->get();
        $template = $request->filled('template') ? $templates->firstWhere('id', (int) $request->input('template')) : $templates->first();
        $version = $template?->versions->first();

        return view('document-engine::create', compact('subject', 'templates', 'template', 'version'));
    }

    public function store(Request $request, DocumentEngine $engine)
    {
        $subject = $this->subject($request);
        $data = $request->validate(['title' => 'required|string|max:255', 'template_version_id' => 'required|integer', 'values' => 'required|array']);
        $template = DocumentTemplateVersion::findOrFail($data['template_version_id']);
        $document = DB::transaction(function () use ($subject, $request, $data, $template, $engine) {
            $document = $engine->create($subject->subject_type, $subject->subject_id, $data['title'], $request->user()->id);
            $engine->revise($document, $template, $this->values($template, $data['values']), $request->user()->id);

            return $document;
        });

        return redirect()->route('document-engine.show', $document)->with('success', 'Przygotowujemy DOCX i PDF.');
    }

    public function show(Request $request, GeneratedDocument $document)
    {
        Gate::authorize('generated-documents.view', $document);
        $versions = $document->versions()->with('templateVersion.template')->get();
        $version = $request->filled('version') ? $versions->firstWhere('id', (int) $request->input('version')) : $versions->first();
        abort_unless($version, 404);

        return view('document-engine::show', compact('document', 'versions', 'version'));
    }

    public function revise(Request $request, GeneratedDocument $document, DocumentEngine $engine)
    {
        Gate::authorize('generated-documents.manage', $document);
        $data = $request->validate(['base_version_id' => 'required|integer', 'values' => 'required|array']);
        DB::transaction(function () use ($document, $data, $request, $engine) {
            GeneratedDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            $base = $document->versions()->firstOrFail();
            abort_unless($base->id === (int) $data['base_version_id'], 409, 'Powstała nowsza wersja. Odśwież dokument.');
            $template = $base->templateVersion;
            $engine->revise($document, $template, $this->values($template, $data['values']), $request->user()->id);
        });

        return redirect()->route('document-engine.show', $document)->with('success', 'Zapisano nową wersję do sprawdzenia.');
    }

    private function values(DocumentTemplateVersion $template, array $values): array
    {
        foreach ($template->fields as $field) {
            $key = $field['name'];
            if (in_array($field['type'], ['paragraphs', 'numbered_list']) && is_string($values[$key] ?? null)) {
                $values[$key] = preg_split('/\R\s*\R/u', trim($values[$key]), -1, PREG_SPLIT_NO_EMPTY);
            }
            if ($field['type'] === 'table') {
                $values[$key] = array_values(array_filter($values[$key] ?? [], fn ($row) => count(array_filter($row, fn ($v) => filled($v))) > 0));
            }
        }

        return $values;
    }

    public function approve(Request $request, GeneratedDocument $document, GeneratedDocumentVersion $version, DocumentEngine $engine)
    {
        Gate::authorize('generated-documents.manage', $document);
        abort_unless($version->generated_document_id === $document->id, 404);
        $request->validate(['confirmed' => 'accepted']);
        $engine->approve($version, $request->user()->id);

        return back()->with('success', 'Zatwierdzono tę wersję dokumentu. Możesz dołączyć ją do odpowiedzi w sprawie.');
    }

    public function download(Request $request, GeneratedDocument $document, GeneratedDocumentVersion $version, string $format, DocumentEngine $engine)
    {
        Gate::authorize('generated-documents.view', $document);
        abort_unless($version->generated_document_id === $document->id, 404);
        $bytes = $engine->bytes($version, $format);
        $filename = Str::slug(mb_substr($document->title, 0, 100)).'-v'.$version->number.'.'.$format;

        return response($bytes, 200, ['Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => ($format === 'pdf' && ! $request->boolean('download') ? 'inline' : 'attachment').'; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
