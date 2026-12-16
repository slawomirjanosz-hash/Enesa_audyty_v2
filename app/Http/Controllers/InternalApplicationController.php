<?php

namespace App\Http\Controllers;

use App\Models\InternalApplication;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class InternalApplicationController extends Controller
{
    public function index()
    {
        abort_unless(InternalApplication::canView(auth()->user()), 403);

        return view('internal-applications.index', [
            'applications' => InternalApplication::query()->orderBy('name')->get(['id', 'name', 'original_filename', 'size', 'updated_at']),
            'canManage' => InternalApplication::canManage(auth()->user()),
        ]);
    }

    public function show(InternalApplication $internalApplication)
    {
        abort_unless(InternalApplication::canView(auth()->user()), 403);

        return view('internal-applications.show', ['application' => $internalApplication, 'canManage' => InternalApplication::canManage(auth()->user())]);
    }

    public function store(Request $request)
    {
        abort_unless(InternalApplication::canManage($request->user()), 403);
        InternalApplication::create($this->validated($request, true));

        return to_route('internal-applications.index')->with('success', 'Dodano aplikację.');
    }

    public function update(Request $request, InternalApplication $internalApplication)
    {
        abort_unless(InternalApplication::canManage($request->user()), 403);
        $internalApplication->update($this->validated($request, false));

        return to_route('internal-applications.index')->with('success', 'Zapisano aplikację.');
    }

    public function destroy(Request $request, InternalApplication $internalApplication)
    {
        abort_unless(InternalApplication::canManage($request->user()), 403);
        $internalApplication->delete();

        return to_route('internal-applications.index')->with('success', 'Usunięto aplikację.');
    }

    private function validated(Request $request, bool $required): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'html_file' => [$required ? 'required' : 'nullable', 'file', 'max:2048', 'extensions:html,htm', 'mimetypes:text/html,text/plain,application/xhtml+xml'],
        ]);
        $attributes = ['name' => $data['name']];
        if ($file = $request->file('html_file')) {
            $html = $file->get();
            if (! mb_check_encoding($html, 'UTF-8') || str_contains($html, "\0")) {
                throw ValidationException::withMessages(['html_file' => 'Wybierz plik HTML zapisany w kodowaniu UTF-8.']);
            }
            $attributes += ['html_content' => $html, 'original_filename' => mb_substr($file->getClientOriginalName(), 0, 255), 'size' => $file->getSize()];
        }

        return $attributes;
    }
}
