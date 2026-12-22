<?php

namespace App\Modules\DocumentEngine\Http;

use App\Http\Controllers\Controller;
use App\Modules\DocumentEngine\Models\DocumentTemplate;
use App\Modules\DocumentEngine\Models\DocumentTemplateVersion;
use App\Modules\DocumentEngine\Services\DocxTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class TemplateController extends Controller
{
    public function index()
    {
        Gate::authorize('document-templates.manage');

        return view('document-engine::templates', ['templates' => DocumentTemplate::with('versions')->orderBy('name')->get()]);
    }

    public function edit(DocumentTemplate $template)
    {
        Gate::authorize('document-templates.manage');

        return view('document-engine::template', ['template' => $template, 'versions' => $template->versions()->get()]);
    }

    private function input(Request $request): array
    {
        $data = $request->validate(['file' => 'required|file|max:10240|extensions:docx', 'fields' => 'required|json', 'notes' => 'nullable|string|max:2000']);
        $fields = json_decode($data['fields'], true, 32, JSON_THROW_ON_ERROR);
        abort_unless(is_array($fields), 422, 'Podaj listę pól szablonu.');

        return [$fields, $data['notes'] ?? null];
    }

    public function store(Request $request, DocxTemplates $service)
    {
        Gate::authorize('document-templates.manage');
        $name = $request->validate(['name' => 'required|string|max:255', 'key' => ['required', 'regex:/^[a-z][a-z0-9-]{0,80}$/', 'unique:document_templates,key']]);
        [$fields, $notes] = $this->input($request);
        $template = DB::transaction(function () use ($name, $request, $fields, $notes, $service) {
            $template = DocumentTemplate::create($name);
            $service->publish($template, $request->file('file')->getRealPath(), $fields, $request->user()->id, $notes);

            return $template;
        });

        return redirect()->route('document-engine.templates.edit', $template)->with('success', 'Dodano szablon.');
    }

    public function version(Request $request, DocumentTemplate $template, DocxTemplates $service)
    {
        Gate::authorize('document-templates.manage');
        [$fields, $notes] = $this->input($request);
        $service->publish($template, $request->file('file')->getRealPath(), $fields, $request->user()->id, $notes);

        return back()->with('success', 'Zapisano nową wersję szablonu. Dotychczasowe dokumenty zachowują swoją wersję.');
    }

    public function update(Request $request, DocumentTemplate $template)
    {
        Gate::authorize('document-templates.manage');
        $data = $request->validate(['name' => 'required|string|max:255', 'active' => 'required|boolean']);
        $template->update($data);

        return back()->with('success', 'Zapisano ustawienia szablonu.');
    }

    public function download(DocumentTemplate $template, DocumentTemplateVersion $version)
    {
        Gate::authorize('document-templates.manage');
        abort_unless($version->document_template_id === $template->id, 404);

        return Storage::disk($version->disk)->download($version->path, $template->key.'-v'.$version->number.'.docx', ['Cache-Control' => 'private, no-store']);
    }
}
