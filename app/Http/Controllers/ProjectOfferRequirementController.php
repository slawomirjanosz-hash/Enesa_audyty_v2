<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\OfferRequirementImportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProjectOfferRequirementController extends Controller
{
    private function access(Project $project, OfferRequirementImportService $importer): void
    {
        $this->authorize('view', $project);
        $this->authorize('update', $project);
        abort_unless($importer->canImport(request()->user()), 403);
    }

    public function create(Request $request, Project $project, OfferRequirementImportService $importer)
    {
        $this->access($project, $importer);
        $data = $request->validate(['offer_id' => ['nullable', 'integer']]);
        $offer = null;
        $preview = null;
        if (! empty($data['offer_id'])) {
            $offer = $importer->availableOffers($request->user())->findOrFail($data['offer_id']);
            $this->authorize('viewPrices', $offer);
            $preview = $importer->extract($offer);
        }

        return view('projects.requirements.from-offer', [
            'project' => $project, 'offer' => $offer, 'preview' => $preview,
            'importedKeys' => $offer ? $project->requirements()->where('source_offer_id', $offer->id)->pluck('source_offer_row_key')->all() : [],
            'offers' => $importer->availableOffers($request->user())->with('company')->latest()->get(['id', 'company_id', 'offer_number', 'offer_full_number', 'offer_slug', 'offer_title', 'status']),
        ]);
    }

    public function store(Request $request, Project $project, OfferRequirementImportService $importer)
    {
        $this->access($project, $importer);
        $data = $request->validate([
            'offer_id' => ['required', 'integer'], 'version' => ['required', 'string', 'size:64'],
            'row_keys' => ['required', 'array', 'min:1', 'max:2000'], 'row_keys.*' => ['required', 'string', 'size:64', 'distinct'],
            'types' => ['required', 'array', 'max:2000'], 'types.*' => ['required', Rule::in(['material', 'service'])],
        ], ['row_keys.required' => 'Zaznacz co najmniej jedną pozycję do pobrania.']);
        $offer = $importer->availableOffers($request->user())->findOrFail($data['offer_id']);
        $this->authorize('viewPrices', $offer);
        $report = $importer->import($project, $offer, $data['row_keys'], $data['types'], $data['version'], $request->user());

        return redirect()->route('projects.show', [$project, 'tab' => 'requirements'])
            ->with('success', "Pobrano z oferty: dodano {$report['inserted']} pozycji, pominięto {$report['duplicates']} już skopiowanych.");
    }
}
