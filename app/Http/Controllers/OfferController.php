<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\CrmOpportunity;
use App\Models\Document;
use App\Models\Offer;
use App\Models\OfferDelegation;
use App\Models\OfferMessage;
use App\Models\OfferRequest;
use App\Models\OfferSavedTemplate;
use App\Models\OfferStatus;
use App\Models\OfferTemplateType;
use App\Models\User;
use App\Services\AuditorAccessService;
use App\Services\CrmActivityLogger;
use App\Services\OfferContentService;
use App\Services\OfferCrmStageSynchronizer;
use App\Support\ListSearch;
use App\Support\OfferDesign;
use App\Support\TableSort;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Mpdf\Mpdf;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\Shared\Html;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\SimpleType\TblWidth;
use PhpOffice\PhpWord\Style\Language;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OfferController extends Controller
{
    public function __construct(
        private readonly OfferContentService $offerContent,
        private readonly OfferCrmStageSynchronizer $crmStageSynchronizer,
    ) {}

    public function index(Request $request): View
    {
        $isTemplate = $request->boolean('template');
        $access = app(AuditorAccessService::class);
        $user = $request->user();
        $query = $access->scopeByCompanyAccess(
            // Keep rich content and embedded photos out of MySQL's sort buffer.
            Offer::query()->select([
                'offers.id', 'offers.offer_number', 'offers.offer_slug', 'offers.offer_full_number',
                'offers.offer_title', 'offers.company_id', 'offers.assigned_user_id', 'offers.created_by_id',
                'offers.kwota_netto', 'offers.status', 'offers.archived_from_status', 'offers.created_at',
            ])->with(['company:id,name', 'assignedUser:id,name']),
            $user,
            'can_view_offers'
        )
            ->where('is_template', $isTemplate)
            ->orderByDesc('created_at');

        $activeStatus = $request->query('status');
        $activeStatus = is_string($activeStatus) && $activeStatus !== '' ? $activeStatus : null;

        ListSearch::apply($query, $request, ['offer_full_number', 'offer_number', 'offer_title'], ['company' => ['name', 'nip'], 'assignedUser' => ['name']]);
        $sortColumns = [
            'number' => 'offer_full_number', 'title' => 'offer_title',
            'company' => Company::select('name')->whereColumn('companies.id', 'offers.company_id')->limit(1),
            'owner' => User::select('name')->whereColumn('users.id', 'offers.assigned_user_id')->limit(1),
            'status' => 'status', 'date' => 'created_at',
        ];
        // Do not expose even the ordering of prices to staff without price access.
        if ($access->hasFullAccess($user) || (! $access->isDelegatedAuditor($user) && $user->can('offers.prices.view'))) {
            $sortColumns['amount'] = 'kwota_netto';
        } else {
            $sortColumns['amount'] = DB::table('offers as sortable_offers')->select('kwota_netto')
                ->whereColumn('sortable_offers.id', 'offers.id')
                ->whereIn('sortable_offers.company_id', $access->accessibleCompanyIds($user, 'can_view_offer_prices'))->limit(1);
        }
        $activeQuery = (clone $query)->where('status', '!=', 'zarchiwizowana');
        if ($activeStatus !== null) {
            $activeQuery->where('status', $activeStatus);
        }
        $offers = TableSort::apply($activeQuery, $request, $sortColumns)->paginate(20)->withQueryString();

        $archivedOffers = null;
        if ($activeStatus === null || $activeStatus === 'zarchiwizowana') {
            $archiveQuery = (clone $query)->where('status', 'zarchiwizowana');
            $archiveSortColumns = array_replace($sortColumns, ['status' => 'archived_from_status']);
            $archivedOffers = TableSort::apply($archiveQuery, $request, $archiveSortColumns, 'archive')
                ->paginate(20, ['*'], 'archive_page')->withQueryString();
        }

        foreach (array_filter([$offers, $archivedOffers]) as $list) {
            $list->each(function (Offer $offer) use ($user) {
                if (! $user->can('viewPrices', $offer)) {
                    $this->offerContent->hidePrices($offer);
                }
            });
        }

        $visibleOffers = $access->scopeByCompanyAccess(
            Offer::query(),
            $user,
            'can_view_offers'
        )->where('is_template', $isTemplate);

        $stats = [
            'w_toku' => (clone $visibleOffers)->where('status', 'w_toku')->count(),
            'wygrana' => (clone $visibleOffers)->where('status', 'wygrana')->count(),
            'przegrana' => (clone $visibleOffers)->where('status', 'przegrana')->count(),
            'zarchiwizowana' => (clone $visibleOffers)->where('status', 'zarchiwizowana')->count(),
        ];

        $statusLabels = OfferStatus::options();

        return view('offers.index', compact('offers', 'archivedOffers', 'stats', 'statusLabels', 'activeStatus'));
    }

    public function create(Request $request): View
    {
        abort_unless(app(AuditorAccessService::class)->hasFullAccess($request->user()), 403);
        $companySettings = CompanySettings::first();
        $companies = Company::clients()->orderBy('name')->get();
        $users = $this->offerAssignableUsers()->get();
        $offerTemplateTypes = OfferTemplateType::where('is_active', true)
            ->with('offerTemplateVersions')
            ->get();

        $offerRequest = $request->filled('offer_request_id')
            ? OfferRequest::with(['company', 'offerFormTemplate'])->find($request->offer_request_id)
            : null;

        $selectedCrmOpportunity = $request->filled('crm_opportunity_id')
            ? CrmOpportunity::with('company')->findOrFail($request->integer('crm_opportunity_id'))
            : null;

        if ($selectedCrmOpportunity && $request->filled('company_id')
            && $selectedCrmOpportunity->company_id !== $request->integer('company_id')) {
            abort(422, 'Wybrany lead nie należy do wskazanej firmy.');
        }

        $selectedCompanyId = $offerRequest?->company_id
            ?? $selectedCrmOpportunity?->company_id
            ?? ($request->filled('company_id') ? $request->integer('company_id') : null);

        $crmOpportunities = CrmOpportunity::with('company')
            ->orderByDesc('created_at')
            ->get();

        $offerTemplates = Offer::where('is_template', true)
            ->orderBy('offer_title')
            ->get();

        $suggestedNumber = Offer::generateNumber();
        $numberExists = Offer::where('offer_number', $suggestedNumber)->exists();

        return view('offers.create', compact(
            'companySettings',
            'companies',
            'users',
            'offerTemplateTypes',
            'offerRequest',
            'crmOpportunities',
            'selectedCrmOpportunity',
            'selectedCompanyId',
            'offerTemplates',
            'suggestedNumber',
            'numberExists',
        ));
    }

    public function getTemplate(Offer $offer): JsonResponse
    {
        $this->authorize('view', $offer);
        $this->authorize('viewPrices', $offer);

        return response()->json([
            'offer_title' => $offer->offer_title,
            'content_subject' => $offer->content_subject,
            'content_scope' => $offer->content_scope,
            'content_deadline' => $offer->content_deadline,
            'content_payment' => $offer->content_payment,
            'price_sections' => $offer->price_sections,
            'text_sections' => $offer->text_sections,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(app(AuditorAccessService::class)->hasFullAccess($request->user()), 403);
        $data = $request->validate([
            'company_id' => ['required', 'exists:companies,id'],
            'offer_number' => ['required', 'string', 'unique:offers,offer_number'],
            'offer_slug' => ['nullable', 'string', 'max:255'],
            'offer_title' => ['nullable', 'string', 'max:500'],
            'status' => ['required', 'string', Rule::in(array_keys(OfferStatus::options()))],
            'assigned_user_id' => ['nullable', 'exists:users,id'],
            'offer_members_present' => ['sometimes', 'accepted'],
            'member_ids' => ['sometimes', 'array'],
            'member_ids.*' => ['required', 'integer', 'distinct', $this->validateOfferMember(...)],
            'kwota_netto' => ['nullable', 'numeric', 'min:0'],
            'valid_until' => ['nullable', 'date'],
            'created_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'offer_template_version_id' => ['nullable', 'exists:offer_template_versions,id'],
            'offer_request_id' => ['nullable', 'exists:offer_requests,id'],
            'crm_opportunity_id' => [
                'nullable',
                'integer',
                Rule::exists('crm_opportunities', 'id')->where(function ($query) use ($request) {
                    $query->where('company_id', $request->input('company_id'))
                        ->whereNull('deleted_at');
                }),
            ],
            // Rich content
            'content_subject' => ['nullable', 'string'],
            'content_scope' => ['nullable', 'string'],
            'content_deadline' => ['nullable', 'string'],
            'content_payment' => ['nullable', 'string'],
            'show_unit_prices' => ['nullable'],
            'show_total' => ['sometimes', 'boolean'],
            'price_sections' => ['nullable', 'string'],
            'text_sections' => ['nullable', 'string'],
            'delegations' => ['nullable', 'string'],
            // Delegation
            'km_do_klienta' => ['nullable', 'numeric', 'min:0'],
            'stawka_km' => ['nullable', 'numeric', 'min:0'],
            'czas_dojazdu_min' => ['nullable', 'numeric', 'min:0'],
            'liczba_wyjazdow' => ['required', 'numeric', 'min:1'],
            'czy_kilkudniowy' => ['boolean'],
            'liczba_noc' => ['required', 'numeric', 'min:0'],
            'liczba_osob' => ['required', 'numeric', 'min:1'],
            'stawka_noc' => ['required', 'numeric', 'min:0'],
        ]);

        $slug = $request->filled('offer_slug')
            ? '_'.Str::slug($request->offer_slug, '_')
            : '';

        $priceSections = null;
        if ($request->filled('price_sections')) {
            $decoded = json_decode($request->input('price_sections'), true);
            $priceSections = is_array($decoded) ? $decoded : null;
        }

        $textSections = null;
        if ($request->filled('text_sections')) {
            $decoded = json_decode($request->input('text_sections'), true);
            $textSections = json_last_error() === JSON_ERROR_NONE
                ? $this->offerContent->normalizeTextSections($decoded)
                : null;
        }

        $this->offerContent->validateSectionPhotos($priceSections, $textSections);

        $delegations = null;
        if ($request->filled('delegations')) {
            $decoded = json_decode($request->input('delegations'), true);
            $delegations = json_last_error() === JSON_ERROR_NONE ? $decoded : null;
        }

        $issuedOn = Carbon::parse($data['created_at'] ?? now())->startOfDay();
        $attributes = [
            'company_id' => $data['company_id'],
            'offer_number' => $data['offer_number'],
            'offer_slug' => $data['offer_slug'] ?? null,
            'offer_full_number' => $data['offer_number'].$slug,
            'offer_title' => $data['offer_title'] ?? null,
            'status' => $data['status'],
            'assigned_user_id' => $data['assigned_user_id'] ?? null,
            'created_by_id' => auth()->id(),
            'kwota_netto' => $data['kwota_netto'] ?? null,
            'valid_until' => $this->resolveValidity($issuedOn, $data['valid_until'] ?? null),
            'notes' => $data['notes'] ?? null,
            'additional_description' => $data['additional_description'] ?? null,
            'offer_template_version_id' => $data['offer_template_version_id'] ?? null,
            'offer_request_id' => $data['offer_request_id'] ?? null,
            'crm_opportunity_id' => $data['crm_opportunity_id'] ?? null,
            'content_subject' => $this->offerContent->cleanHtml($data['content_subject'] ?? null),
            'content_scope' => $this->offerContent->cleanHtml($data['content_scope'] ?? null),
            'content_deadline' => $this->offerContent->cleanHtml($data['content_deadline'] ?? null),
            'content_payment' => $this->offerContent->cleanHtml($data['content_payment'] ?? null),
            'show_unit_prices' => $request->input('show_unit_prices') === '1',
            'show_total' => $request->boolean('show_total', true),
            'price_sections' => $priceSections,
            'text_sections' => $textSections,
            'delegations' => $delegations,
        ];

        $offer = DB::transaction(function () use ($attributes, $data): Offer {
            $offer = Offer::create($attributes);
            $offer->members()->sync($data['member_ids'] ?? []);

            return $offer;
        });

        if (! empty($data['created_at'])) {
            $offer->created_at = Carbon::parse($data['created_at']);
            $offer->save();
        }

        OfferDelegation::create([
            'offer_id' => $offer->id,
            'km_do_klienta' => $data['km_do_klienta'] ?? null,
            'stawka_km' => $data['stawka_km'] ?? 1.10,
            'czas_dojazdu_min' => $data['czas_dojazdu_min'] ?? null,
            'liczba_wyjazdow' => $data['liczba_wyjazdow'],
            'czy_kilkudniowy' => $request->boolean('czy_kilkudniowy'),
            'liczba_noc' => $data['liczba_noc'],
            'liczba_osob' => $data['liczba_osob'],
            'stawka_noc' => $data['stawka_noc'],
        ]);

        if (! empty($data['offer_request_id'])) {
            OfferRequest::where('id', $data['offer_request_id'])
                ->update(['status' => 'w_toku']);
        }

        if ($offer->crm_opportunity_id) {
            app(CrmActivityLogger::class)->offerLinked($offer, $offer->crmOpportunity);
        }

        $this->crmStageSynchronizer->synchronize($offer);

        return redirect()->route('offers.show', $offer)
            ->with('success', 'Oferta '.$offer->offer_full_number.' została utworzona.');
    }

    public function show(Offer $offer): View
    {
        $this->authorize('view', $offer);
        $companySettings = CompanySettings::first();
        $offer->load([
            'company',
            'assignedUser',
            'createdBy',
            'offerTemplateVersion',
            'offerRequest',
            'crmOpportunity',
            'offerDelegation',
            'offerMessages.user',
        ]);

        if (! auth()->user()->can('viewPrices', $offer)) {
            $this->offerContent->hidePrices($offer);
        }
        if ($offer->offerRequest && ! auth()->user()->can('view', $offer->offerRequest)) {
            $offer->setRelation('offerRequest', null);
        }

        return view('offers.show', compact('offer', 'companySettings'));
    }

    public function edit(Offer $offer): View
    {
        $this->authorize('update', $offer);
        $editorCreatedAt = $this->safeEditorDate($offer, 'created_at') ?? now();
        $editorValidUntil = $this->safeEditorDate($offer, 'valid_until');
        if (! $editorValidUntil || $editorValidUntil->lt($editorCreatedAt->copy()->startOfDay())) {
            $editorValidUntil = $editorCreatedAt->copy()->addDays(Offer::DEFAULT_VALIDITY_DAYS);
        }
        $editorPriceSections = $this->safeEditorArray($offer, 'price_sections');
        $editorTextSections = $this->safeEditorArray($offer, 'text_sections');
        $editorDelegations = $this->safeEditorArray($offer, 'delegations');
        $editorUsesLegacyDelegation = $offer->getRawOriginal('delegations') === null;
        $companySettings = CompanySettings::first();
        $companies = Company::clients()->orderBy('name')->get();
        $users = $this->offerAssignableUsers()->get();
        $offerTemplateTypes = OfferTemplateType::where('is_active', true)
            ->with('offerTemplateVersions')
            ->get();
        $offerRequest = $offer->offerRequest;
        if ($offerRequest && ! auth()->user()->can('view', $offerRequest)) {
            $offerRequest = null;
        }

        $crmOpportunities = CrmOpportunity::with('company')
            ->orderByDesc('created_at')
            ->get();

        $suggestedNumber = $offer->offer_number;
        $numberExists = false;

        return view('offers.edit', compact(
            'companySettings',
            'offer',
            'companies',
            'users',
            'offerTemplateTypes',
            'offerRequest',
            'crmOpportunities',
            'suggestedNumber',
            'numberExists',
            'editorCreatedAt',
            'editorValidUntil',
            'editorPriceSections',
            'editorTextSections',
            'editorDelegations',
            'editorUsesLegacyDelegation',
        ));
    }

    private function resolveValidity(Carbon $issuedOn, ?string $value): string
    {
        $until = $value ? Carbon::parse($value)->startOfDay() : $issuedOn->copy()->addDays(Offer::DEFAULT_VALIDITY_DAYS);
        if ($until->lt($issuedOn)) {
            throw ValidationException::withMessages(['valid_until' => 'Termin ważności nie może być wcześniejszy od daty wystawienia.']);
        }

        return $until->toDateString();
    }

    private function safeEditorDate(Offer $offer, string $attribute): ?Carbon
    {
        $value = $offer->getRawOriginal($attribute);

        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable $exception) {
            Log::warning('Offer editor ignored an invalid date', [
                'offer_id' => $offer->id,
                'attribute' => $attribute,
                'value' => $value,
                'exception' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    private function safeEditorArray(Offer $offer, string $attribute): array
    {
        $value = $offer->getRawOriginal($attribute);

        if ($value === null || $value === '') {
            return [];
        }

        if (is_array($value)) {
            return $value;
        }

        $decoded = json_decode((string) $value, true, flags: JSON_INVALID_UTF8_SUBSTITUTE);

        if (! is_array($decoded)) {
            Log::warning('Offer editor ignored invalid structured data', [
                'offer_id' => $offer->id,
                'attribute' => $attribute,
                'json_error' => json_last_error_msg(),
            ]);

            return [];
        }

        return $decoded;
    }

    private function offerAssignableUsers()
    {
        return User::query()->where('is_active', true)
            ->whereHas('roles')
            ->whereDoesntHave('roles', fn ($roles) => $roles->whereIn('name', ['client_admin', 'client_user']))
            ->orderBy('name');
    }

    private function validateOfferMember(string $attribute, mixed $value, \Closure $fail): void
    {
        if (! is_numeric($value) || ! $this->offerAssignableUsers()->whereKey($value)->exists()) {
            $fail('Wybierz aktywnego pracownika.');
        }
    }

    public function update(Request $request, Offer $offer): RedirectResponse
    {
        $this->authorize('update', $offer);
        $previousStatus = $offer->status;
        $previousOpportunityId = $offer->crm_opportunity_id;
        $data = $request->validate([
            'company_id' => $offer->is_template
                ? ['nullable', 'exists:companies,id']
                : ['required', 'exists:companies,id'],
            'offer_number' => ['required', 'string', 'unique:offers,offer_number,'.$offer->id],
            'offer_slug' => ['nullable', 'string', 'max:255'],
            'offer_title' => ['nullable', 'string', 'max:500'],
            'status' => ['required', 'string', Rule::in(array_keys(OfferStatus::options()))],
            'assigned_user_id' => ['nullable', 'exists:users,id'],
            'offer_members_present' => ['sometimes', 'accepted'],
            'member_ids' => ['sometimes', 'array'],
            'member_ids.*' => ['required', 'integer', 'distinct', $this->validateOfferMember(...)],
            'kwota_netto' => ['nullable', 'numeric', 'min:0'],
            'valid_until' => ['nullable', 'date'],
            'created_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'offer_template_version_id' => ['nullable', 'exists:offer_template_versions,id'],
            'offer_request_id' => ['nullable', 'exists:offer_requests,id'],
            'crm_opportunity_id' => [
                'nullable',
                'integer',
                Rule::exists('crm_opportunities', 'id')->where(function ($query) use ($request) {
                    $query->where('company_id', $request->input('company_id'))
                        ->whereNull('deleted_at');
                }),
            ],
            // Rich content
            'content_subject' => ['nullable', 'string'],
            'content_scope' => ['nullable', 'string'],
            'content_deadline' => ['nullable', 'string'],
            'content_payment' => ['nullable', 'string'],
            'show_unit_prices' => ['nullable'],
            'show_total' => ['sometimes', 'boolean'],
            'use_signature' => ['sometimes', 'boolean'],
            'show_job_title' => ['sometimes', 'boolean'],
            'price_sections' => ['nullable', 'string'],
            'text_sections' => ['nullable', 'string'],
            'delegations' => ['nullable', 'string'],
            // Delegation
            'km_do_klienta' => ['nullable', 'numeric', 'min:0'],
            'stawka_km' => ['nullable', 'numeric', 'min:0'],
            'czas_dojazdu_min' => ['nullable', 'numeric', 'min:0'],
            'liczba_wyjazdow' => ['required', 'numeric', 'min:1'],
            'czy_kilkudniowy' => ['boolean'],
            'liczba_noc' => ['required', 'numeric', 'min:0'],
            'liczba_osob' => ['required', 'numeric', 'min:1'],
            'stawka_noc' => ['required', 'numeric', 'min:0'],
        ]);

        $slug = $request->filled('offer_slug')
            ? '_'.Str::slug($request->offer_slug, '_')
            : '';

        $priceSections = null;
        if ($request->filled('price_sections')) {
            $decoded = json_decode($request->input('price_sections'), true);
            $priceSections = is_array($decoded) ? $decoded : null;
        }

        $textSections = null;
        if ($request->filled('text_sections')) {
            $decoded = json_decode($request->input('text_sections'), true);
            $textSections = json_last_error() === JSON_ERROR_NONE
                ? $this->offerContent->normalizeTextSections($decoded)
                : null;
        }

        $this->offerContent->validateSectionPhotos($priceSections, $textSections);

        $delegations = null;
        if ($request->filled('delegations')) {
            $decoded = json_decode($request->input('delegations'), true);
            $delegations = json_last_error() === JSON_ERROR_NONE ? $decoded : null;
        }

        $signatureUserId = $offer->signature_user_id;
        if (array_key_exists('use_signature', $data)) {
            $actor = $request->user();
            if ($request->boolean('use_signature')) {
                if (! $actor->signature_data || ($signatureUserId && (int) $signatureUserId !== $actor->id)) {
                    throw ValidationException::withMessages(['use_signature' => 'Możesz dołączyć wyłącznie własny zapisany podpis do niepodpisanej oferty.']);
                }
                $signatureUserId = $actor->id;
            } elseif ((int) $signatureUserId === $actor->id) {
                $signatureUserId = null;
            }
        }

        $issuedOn = Carbon::parse($data['created_at'] ?? $this->safeEditorDate($offer, 'created_at') ?? now())->startOfDay();
        $attributes = [
            'signature_user_id' => $signatureUserId,
            'show_job_title' => $request->boolean('show_job_title', $offer->show_job_title ?? true),
            'company_id' => $offer->is_template ? null : $data['company_id'],
            'offer_number' => $data['offer_number'],
            'offer_slug' => $data['offer_slug'] ?? null,
            'offer_full_number' => $data['offer_number'].$slug,
            'offer_title' => $data['offer_title'] ?? null,
            'status' => $data['status'],
            'assigned_user_id' => $data['assigned_user_id'] ?? null,
            'kwota_netto' => $data['kwota_netto'] ?? null,
            'valid_until' => $this->resolveValidity($issuedOn, $data['valid_until'] ?? null),
            'notes' => $data['notes'] ?? null,
            'additional_description' => $data['additional_description'] ?? null,
            'offer_template_version_id' => $data['offer_template_version_id'] ?? null,
            'offer_request_id' => $data['offer_request_id'] ?? null,
            'crm_opportunity_id' => $data['crm_opportunity_id'] ?? null,
            'content_subject' => $this->offerContent->cleanHtml($data['content_subject'] ?? null),
            'content_scope' => $this->offerContent->cleanHtml($data['content_scope'] ?? null),
            'content_deadline' => $this->offerContent->cleanHtml($data['content_deadline'] ?? null),
            'content_payment' => $this->offerContent->cleanHtml($data['content_payment'] ?? null),
            'show_unit_prices' => $request->input('show_unit_prices') === '1',
            'show_total' => $request->boolean('show_total', $offer->show_total ?? true),
            'price_sections' => $priceSections,
            'text_sections' => $textSections,
            'delegations' => $delegations,
        ];

        DB::transaction(function () use ($offer, $attributes, $data): void {
            Offer::query()->lockForUpdate()->findOrFail($offer->id);
            $offer->update($attributes);
            if (isset($data['offer_members_present']) || isset($data['member_ids'])) {
                $offer->members()->sync($data['member_ids'] ?? []);
            }
        });

        if (! empty($data['created_at'])) {
            $offer->created_at = Carbon::parse($data['created_at']);
            $offer->save();
        }

        if ($offer->crm_opportunity_id && $offer->crm_opportunity_id !== $previousOpportunityId) {
            app(CrmActivityLogger::class)->offerLinked($offer, $offer->crmOpportunity);
        }

        if ($offer->status !== $previousStatus) {
            app(CrmActivityLogger::class)->offerStatusChanged($offer, $previousStatus, $offer->status);
        }

        $this->crmStageSynchronizer->synchronize($offer);

        if ($delegations === []) {
            $offer->offerDelegation?->delete();
        } else {
            $delegation = $offer->offerDelegation ?? new OfferDelegation(['offer_id' => $offer->id]);
            $delegation->fill([
                'km_do_klienta' => $data['km_do_klienta'] ?? null,
                'stawka_km' => $data['stawka_km'] ?? 1.10,
                'czas_dojazdu_min' => $data['czas_dojazdu_min'] ?? null,
                'liczba_wyjazdow' => $data['liczba_wyjazdow'],
                'czy_kilkudniowy' => $request->boolean('czy_kilkudniowy'),
                'liczba_noc' => $data['liczba_noc'],
                'liczba_osob' => $data['liczba_osob'],
                'stawka_noc' => $data['stawka_noc'],
            ])->save();
        }

        return ($request->user()->can('view', $offer) ? redirect()->route('offers.show', $offer) : redirect()->route('offers.index'))
            ->with('success', 'Oferta '.$offer->offer_full_number.' została zaktualizowana.');
    }

    public function updateStatus(Request $request, Offer $offer): RedirectResponse
    {
        $this->authorize('update', $offer);
        $this->authorize('view', $offer);
        $data = $request->validate([
            'status' => [Rule::excludeIf($request->filled('new_status')), 'required', 'string', Rule::in(array_keys(OfferStatus::options()))],
            'new_status' => ['nullable', 'string', 'max:100', 'regex:/^[\pL\pN][\pL\pN ._()\/-]*$/u'],
            'won_as' => ['nullable', 'in:audyt,projekt,inne'],
            'create_project' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($offer, $data): void {
            $offer = Offer::query()->lockForUpdate()->findOrFail($offer->id);
            $newStatus = $data['new_status'] ?? null;
            if ($newStatus !== null) {
                $normalized = Str::lower($newStatus);
                $reserved = array_merge(array_keys(OfferStatus::BUILT_IN), array_values(OfferStatus::BUILT_IN));
                // Match the case and accent insensitivity of the production database.
                $fold = fn (string $value): string => Str::lower(Str::ascii($value));
                if (in_array($fold($newStatus), array_map($fold, $reserved), true)) {
                    throw ValidationException::withMessages(['new_status' => 'Status o tej nazwie jest już dostępny na liście.']);
                }

                $data['status'] = OfferStatus::firstOrCreate(['normalized_name' => $normalized], ['name' => $newStatus])->name;
            }

            $previousStatus = $offer->status;
            $offer->update(Arr::only($data, ['status', 'won_as']));

            if ($offer->status !== $previousStatus) {
                app(CrmActivityLogger::class)->offerStatusChanged($offer, $previousStatus, $offer->status);
            }

            $this->crmStageSynchronizer->synchronize($offer);
        });

        if ($request->boolean('create_project') && $offer->fresh()->status === 'wygrana' && ! $offer->is_template
            && app(AuditorAccessService::class)->hasFullAccess($request->user())
            && $request->user()->can('projects.create') && CompanySettings::moduleIsEnabled('projects')) {
            return redirect()->route('projects.index', ['from_offer' => $offer->id])
                ->with('success', 'Status oferty został zaktualizowany. Uzupełnij dane nowego projektu.');
        }

        return redirect()->back()->with('success', 'Status oferty został zaktualizowany.');
    }

    public function storeMessage(Request $request, Offer $offer): RedirectResponse
    {
        $this->authorize('update', $offer);
        $data = $request->validate([
            'tresc' => ['required', 'string'],
            'is_internal' => ['boolean'],
        ]);

        OfferMessage::create([
            'offer_id' => $offer->id,
            'user_id' => auth()->id(),
            'tresc' => $data['tresc'],
            'is_internal' => $request->boolean('is_internal'),
        ]);

        return redirect()->back()->with('success', 'Wiadomość została dodana.')->withFragment('messages');
    }

    public function pdf(Request $request, Offer $offer): Response
    {
        $this->authorize('view', $offer);
        $this->authorize('viewPrices', $offer);
        try {
            $mpdf = $this->buildOfferPdf(
                $offer,
                $request->has('unit') ? $request->boolean('unit') : null,
                $request->boolean('sections_only'),
            );
            $filename = $offer->documentFilename('pdf');

            return response($mpdf->Output($filename, 'S'), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ]);
        } catch (\Throwable $e) {
            Log::error('mPDF generation failed', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            throw $e;
        }
    }

    public function saveToStorage(Offer $offer): RedirectResponse
    {
        $this->authorize('update', $offer);
        $offer->loadMissing('company');

        $mpdf = $this->buildOfferPdf($offer);
        $binary = $mpdf->Output('', 'S');

        $filename = $offer->documentFilename('pdf');
        $companyFolder = $offer->company?->folderSlug() ?? ('firma_'.$offer->company_id);
        $relativePath = 'documents/'.$companyFolder.'/'.Str::uuid().'.pdf';
        $existingDocument = Document::query()
            ->where('offer_id', $offer->id)
            ->where('type', 'offer_pdf')
            ->first();
        $previousPath = $existingDocument?->stored_path;

        abort_unless(Storage::disk('local')->put($relativePath, $binary), 500, 'Nie udało się zapisać PDF oferty.');

        Document::updateOrCreate(
            ['offer_id' => $offer->id, 'type' => 'offer_pdf'],
            [
                'company_id' => $offer->company_id,
                'original_filename' => $filename,
                'stored_path' => $relativePath,
                'mime_type' => 'application/pdf',
                'size' => strlen($binary),
                'uploaded_by' => null,
            ]
        );

        if ($previousPath && $previousPath !== $relativePath) {
            Storage::disk('local')->delete($previousPath);
        }

        return redirect()->back()->with('success', 'PDF oferty został zapisany w dokumentach firmy.');
    }

    public function previewDesign(Request $request): Response
    {
        $data = $request->validate(['style' => ['required', 'string', Rule::in(array_keys(OfferDesign::STYLES))]]);
        $offer = new Offer([
            'offer_number' => 'OF_PRZYKLAD_001', 'offer_full_number' => 'OF_PRZYKLAD_001',
            'offer_title' => 'Modernizacja instalacji i poprawa efektywności energetycznej',
            'status' => 'w_toku', 'show_unit_prices' => true, 'show_total' => true,
            'text_sections' => [
                ['name' => 'Przedmiot oferty', 'content' => '<p>Przykładowa oferta obejmuje analizę instalacji i opracowanie wariantów modernizacji. Dane służą wyłącznie do prezentacji wyglądu dokumentu.</p>', 'placement' => 'before_price'],
                ['name' => 'Zakres prac', 'content' => '<ul><li>Przegląd dokumentacji i pomiary instalacji</li><li>Obliczenia oraz zalecenia dla zakładu</li></ul>', 'placement' => 'before_price'],
                ['name' => 'Warunki realizacji', 'content' => '<p>Termin realizacji: 30 dni od uzgodnienia zakresu. Warunki płatności: 14 dni od wystawienia faktury.</p>', 'placement' => 'after_price'],
            ],
            'price_sections' => [['name' => 'Zakres podstawowy', 'rows' => [
                ['opis' => 'Pomiary i analiza techniczna', 'ilosc' => 1, 'jedn' => 'kpl.', 'cena_jedn' => 12500, 'z_narzutem' => 12500],
                ['opis' => 'Raport i warianty modernizacji', 'ilosc' => 2, 'jedn' => 'szt.', 'cena_jedn' => 2500, 'z_narzutem' => 5000],
            ]]],
        ]);
        $offer->design_style = $data['style'];
        $offer->created_at = now();
        $offer->setRelation('company', new Company(['name' => 'Przykładowy Odbiorca Sp. z o.o.', 'address' => 'ul. Przemysłowa 12', 'city' => 'Warszawa', 'nip' => '1234567890']));
        $offer->setRelation('assignedUser', $request->user())->setRelation('offerDelegation', null)->setRelation('signatureUser', null);
        $pdf = $this->buildOfferPdf($offer);

        return response($pdf->Output('', 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Podglad_oferty.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function buildOfferPdf(Offer $offer, ?bool $forceUnitPrices = null, bool $sectionsOnly = false): Mpdf
    {
        $offer->loadMissing(['company', 'assignedUser', 'offerDelegation']);
        $companySettings = CompanySettings::first();

        $offer->content_subject = $this->offerContent->cleanHtml($offer->content_subject);
        $offer->content_scope = $this->offerContent->cleanHtml($offer->content_scope);
        $offer->content_deadline = $this->offerContent->cleanHtml($offer->content_deadline);
        $offer->content_payment = $this->offerContent->cleanHtml($offer->content_payment);

        if ($forceUnitPrices !== null) {
            $offer->show_unit_prices = $forceUnitPrices;
        }

        $logoBase64 = $companySettings?->logoDataUri();

        $signature = $this->offerContent->signatureFor($offer);
        $html = view('offers.pdf', compact('offer', 'companySettings', 'logoBase64', 'sectionsOnly', 'signature'))->render();

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'use_kwt' => true,
            'margin_top' => 12,
            'margin_bottom' => 20,
            'margin_left' => 15,
            'margin_right' => 15,
            'setAutoTopMargin' => false,
            'setAutoBottomMargin' => false,
        ]);

        $mpdf->WriteHTML($html);

        return $mpdf;
    }

    public function downloadWord(Offer $offer): BinaryFileResponse
    {
        $this->authorize('view', $offer);
        $this->authorize('viewPrices', $offer);
        $offer->load(['company', 'offerRequest']);
        $companySettings = CompanySettings::first();
        $ownerName = $companySettings?->name ?: config('app.name', 'Firma');
        $design = OfferDesign::profile($offer->designStyle());

        Settings::setOutputEscapingEnabled(true);
        $phpWord = new PhpWord;
        $phpWord->getSettings()->setThemeFontLang(new Language('pl-PL'));
        $phpWord->setDefaultFontName($design['word_font']);
        $phpWord->setDefaultFontSize($design['body_size']);
        if ($offer->designStyle() !== OfferDesign::DEFAULT) {
            $phpWord->setDefaultParagraphStyle(['spaceAfter' => 0, 'spaceBefore' => 0]);
        }

        $green = ltrim(($companySettings ?? new CompanySettings)->primaryColor(), '#');
        $lightGreen = ltrim(($companySettings ?? new CompanySettings)->documentHeaderColor(), '#');
        $borderColor = 'D8D8D8';
        $pageW = Converter::cmToTwip(17); // 21 - 2 - 2

        $section = $phpWord->addSection([
            'marginTop' => Converter::cmToTwip(1.8),
            'marginBottom' => Converter::cmToTwip(2),
            'marginLeft' => Converter::cmToTwip(2),
            'marginRight' => Converter::cmToTwip(2),
        ]);

        // ── HEADER: logo + numer oferty ──────────────────────────────────────
        $hTable = $section->addTable([
            'borderSize' => 0, 'borderColor' => 'FFFFFF', 'cellMargin' => 0,
            'width' => $pageW, 'unit' => TblWidth::TWIP,
        ]);
        $hRow = $hTable->addRow(Converter::cmToTwip(1.4));

        $leftHeader = $hRow->addCell(Converter::cmToTwip(8), ['borderColor' => 'FFFFFF', 'borderSize' => 0]);
        $rightHeader = $hRow->addCell(Converter::cmToTwip(9), ['borderColor' => 'FFFFFF', 'borderSize' => 0, 'valign' => 'center']);
        $logoCell = $design['reverse_header'] ? $rightHeader : $leftHeader;
        $logoPath = public_path('images/logo.png');
        if ($offer->designStyle() !== OfferDesign::DEFAULT && $companySettings?->logo_data) {
            $logoBytes = base64_decode($companySettings->logo_data, true);
            $size = $logoBytes === false || str_contains($logoBytes, 'zip://') || str_ends_with(strtolower($logoBytes), '.php') ? false : @getimagesizefromstring($logoBytes);
            if ($size && $size[0] > 0 && $size[1] > 0) {
                $scale = min(90 / $size[0], 45 / $size[1]);
                $logoCell->addImage($logoBytes, ['width' => max(1, (int) round($size[0] * $scale)), 'height' => max(1, (int) round($size[1] * $scale)), 'alignment' => $design['reverse_header'] ? Jc::RIGHT : Jc::LEFT]);
            } else {
                $logoCell->addText($ownerName, ['bold' => true, 'size' => 18, 'color' => $green]);
            }
        } elseif (file_exists($logoPath)) {
            $logoCell->addImage($logoPath, ['width' => 110, 'height' => 36]);
        } else {
            $logoCell->addText($ownerName, ['bold' => true, 'size' => 18, 'color' => $green]);
        }

        $numCell = $design['reverse_header'] ? $leftHeader : $rightHeader;
        $numCell->addText(
            'OFERTA NR '.($offer->offer_number ?? $offer->id),
            ['bold' => true, 'size' => 11, 'color' => $green],
            ['alignment' => $design['reverse_header'] ? Jc::LEFT : Jc::RIGHT]
        );
        $numCell->addText(
            'Data wystawienia: '.($offer->created_at?->format('d.m.Y') ?? '—'),
            ['size' => 9, 'color' => '888888'],
            ['alignment' => $design['reverse_header'] ? Jc::LEFT : Jc::RIGHT]
        );

        // Odstęp pod nagłówkiem, bez dekoracyjnego separatora.
        $section->addText('', [], [
            'spaceAfter' => Converter::pointToTwip(12),
        ]);

        // ── TYTUŁ OFERTY ─────────────────────────────────────────────────────
        if ($offer->offer_title) {
            $section->addText(
                $offer->offer_title,
                ['bold' => true, 'size' => $design['title_size'], 'color' => '1A1A1A'],
                ['alignment' => $design['title_align'] === 'left' ? Jc::LEFT : Jc::CENTER, 'spaceAfter' => Converter::pointToTwip(4)]
            );
            $section->addText(
                'Oferta handlowa przygotowana przez '.$ownerName,
                ['size' => 10, 'color' => '888888', 'italic' => true],
                ['alignment' => $design['title_align'] === 'left' ? Jc::LEFT : Jc::CENTER, 'spaceAfter' => Converter::pointToTwip(14)]
            );
        }

        // ── WYSTAWCA / ODBIORCA ──────────────────────────────────────────────
        $pTable = $section->addTable([
            'borderSize' => 6,
            'borderColor' => $borderColor,
            'cellMargin' => 120, 'cellSpacing' => 0,
            'width' => $pageW,
            'unit' => TblWidth::TWIP,
        ]);
        $pRow = $pTable->addRow();

        $halfW = Converter::cmToTwip($design['stack_parties'] ? 17 : 8.3);

        $partyFill = $design['party_fill'] ? $lightGreen : 'FFFFFF';
        $wCell = $pRow->addCell($halfW, ['bgColor' => $partyFill, 'valign' => 'top']);
        $wCell->addText('WYSTAWCA OFERTY', ['size' => 8, 'color' => '7A9E90', 'bold' => true]);
        $wCell->addText($this->offerContent->partyName($ownerName), ['bold' => true, 'size' => 11, 'color' => $green]);
        if ($companySettings?->address) {
            $wCell->addText($companySettings->address, ['size' => 10]);
        }
        if ($companySettings?->postcode || $companySettings?->city) {
            $wCell->addText(trim(($companySettings->postcode ?? '').' '.($companySettings->city ?? '')), ['size' => 10]);
        }
        if ($companySettings?->nip) {
            $wCell->addText('NIP: '.$companySettings->nip, ['size' => 10]);
        }
        if ($companySettings?->email) {
            $wCell->addText($companySettings->email, ['size' => 10]);
        }

        if ($design['stack_parties']) {
            $pRow = $pTable->addRow();
        }
        $oCell = $pRow->addCell($halfW, ['bgColor' => $partyFill, 'valign' => 'top']);
        $oCell->addText('ODBIORCA OFERTY', ['size' => 8, 'color' => '7A9E90', 'bold' => true]);
        $oCell->addText($this->offerContent->partyName($offer->company?->name ?? '—'), ['bold' => true, 'size' => 11]);
        if ($offer->company?->address) {
            $oCell->addText($offer->company->address, ['size' => 10]);
        }
        if ($offer->company?->postcode || $offer->company?->city) {
            $oCell->addText(trim(($offer->company->postcode ?? '').' '.($offer->company->city ?? '')), ['size' => 10]);
        }
        if ($offer->company?->nip) {
            $oCell->addText('NIP: '.$offer->company->nip, ['size' => 10]);
        }
        if ($offer->company?->email) {
            $oCell->addText($offer->company->email, ['size' => 10]);
        }

        $section->addTextBreak(1);

        // ── HELPER: nagłówek sekcji ───────────────────────────────────────────
        $headingNumber = 0;
        $addSectionHeader = function (string $label) use ($section, $green, $design, &$headingNumber) {
            $label = ($design['numbered'] ? str_pad((string) ++$headingNumber, 2, '0', STR_PAD_LEFT).'  ' : '').$label;
            $section->addText($label, ['size' => $design['heading_size'], 'color' => $green, 'bold' => true], [
                'spaceAfter' => Converter::pointToTwip(6),
                ...($design['word_font'] !== 'Calibri' ? ['keepNext' => true] : []),
            ]);
        };

        // Tekst oferty jest wspólny dla PDF i DOCX. Starsze oferty, które nie
        // mają jeszcze JSON-a sekcji, zachowują dotychczasowy układ.
        $textSections = $this->offerContent->normalizeTextSections($offer->text_sections ?? []);
        if (empty($textSections)) {
            $textSections = $this->offerContent->normalizeTextSections([
                ['name' => 'Przedmiot oferty', 'content' => $offer->content_subject ?? '', 'placement' => 'before_price'],
                ['name' => 'Zakres prac', 'content' => $offer->content_scope ?? '', 'placement' => 'before_price'],
                ['name' => 'Termin realizacji', 'content' => $offer->content_deadline ?? '', 'placement' => 'after_price'],
                ['name' => 'Warunki płatności', 'content' => $offer->content_payment ?? '', 'placement' => 'after_price'],
            ]) ?? [];
        }

        $beforePriceSections = array_values(array_filter(
            $textSections,
            fn (array $item) => $item['placement'] === 'before_price'
        ));
        $afterPriceSections = array_values(array_filter(
            $textSections,
            fn (array $item) => $item['placement'] === 'after_price'
        ));

        $addPhotos = function (array $item) use ($section): void {
            foreach ($this->offerContent->sectionPhotos($item) as $photo) {
                $section->addImage($photo['bytes'], [
                    'width' => max(1, (int) round($photo['width'] * 0.75)),
                    'height' => max(1, (int) round($photo['height'] * 0.75)),
                    'alignment' => Jc::CENTER,
                ]);
            }
        };

        $addTextSection = function (array $item) use ($section, $addSectionHeader, $addPhotos): void {
            if (trim(strip_tags($item['content'])) === '' && empty($item['photos'])) {
                return;
            }

            $addSectionHeader($item['name']);
            Html::addHtml($section, $this->offerContent->wordHtml($item['content']), false, false);
            $addPhotos($item);
            $section->addTextBreak(1);
        };

        foreach ($beforePriceSections as $textSection) {
            $addTextSection($textSection);
        }

        // ── WYCENA ───────────────────────────────────────────────────────────
        $priceSections = $offer->price_sections ?? [];
        $grandTotal = 0;

        if (! empty($priceSections)) {
            $addSectionHeader('Wycena');

            foreach ($priceSections as $ps) {
                if ((count($priceSections) > 1 || ! empty($ps['photos'])) && ! empty($ps['name'])) {
                    $section->addText(
                        $ps['name'],
                        ['bold' => true, 'size' => 11, 'color' => $green],
                        ['spaceBefore' => Converter::pointToTwip(6), 'spaceAfter' => Converter::pointToTwip(3)]
                    );
                }

                // Szerokości kolumn: 1+6.5+2+1.5+3+3 = 17 cm
                $colW = [
                    Converter::cmToTwip(1),
                    Converter::cmToTwip(6.5),
                    Converter::cmToTwip(2),
                    Converter::cmToTwip(1.5),
                    Converter::cmToTwip(3),
                    Converter::cmToTwip(3),
                ];
                if (! $offer->show_unit_prices) {
                    $colW = array_slice($colW, 0, 4);
                    $colW[1] = Converter::cmToTwip(12.5);
                }

                if ($offer->designStyle() !== OfferDesign::DEFAULT) {
                    $colW = array_map(Converter::cmToTwip(...), [0.8, 7.2, 1.4, 1.4, 3, 3.2]);
                }

                $priceTable = $section->addTable([
                    'borderSize' => 4,
                    'borderColor' => 'E0E0E0',
                    'cellMargin' => $design['cell_margin'], 'cellSpacing' => 0,
                    'width' => $pageW,
                    'unit' => TblWidth::TWIP,
                    'columnWidths' => $colW,
                ]);

                $th = $priceTable->addRow(Converter::cmToTwip(0.8));
                $priceHeaders = [
                    ['#',               $colW[0]],
                    ['Opis',            $colW[1]],
                    ['Ilość',           $colW[2]],
                    ['Jedn.',           $colW[3]],
                ];
                if ($offer->show_unit_prices) {
                    $priceHeaders[] = ['Cena jedn. (zł)', $colW[4]];
                    $priceHeaders[] = ['Razem (zł)', $colW[5]];
                }
                foreach ($priceHeaders as $column => [$h, $w]) {
                    $th->addCell($w, ['bgColor' => $lightGreen])
                        ->addText($h, ['bold' => true, 'size' => 9, 'color' => '1A1A1A'], ['alignment' => $column >= 4 ? Jc::RIGHT : (in_array($column, [2, 3], true) ? Jc::CENTER : Jc::LEFT)]);
                }

                $rows = $ps['rows'] ?? [];
                $sectionTotal = 0;
                foreach ($rows as $i => $row) {
                    $znarzutem = (float) ($row['z_narzutem'] ?? 0);
                    $sectionTotal += $znarzutem;
                    $grandTotal += $znarzutem;

                    $dr = $priceTable->addRow();
                    $dr->addCell($colW[0])->addText($i + 1, ['size' => 10]);
                    $dr->addCell($colW[1])->addText($row['opis'] ?? '—', ['size' => 10]);
                    $dr->addCell($colW[2])->addText($row['ilosc'] ?? '', ['size' => 10], ['alignment' => Jc::CENTER]);
                    $dr->addCell($colW[3])->addText($row['jedn'] ?? '', ['size' => 10], ['alignment' => Jc::CENTER]);
                    if ($offer->show_unit_prices) {
                        $dr->addCell($colW[4])->addText($this->offerContent->sellingUnitPrice($row), ['size' => 10], ['alignment' => Jc::RIGHT]);
                        $dr->addCell($colW[5], ['bgColor' => 'F5F5F5'])
                            ->addText(number_format($znarzutem, 2, ',', ' '), ['bold' => true, 'size' => 10], ['alignment' => Jc::RIGHT]);
                    }
                }

                $addPhotos($ps);
                $section->addTextBreak(1);
            }

            // Łącznie netto
            if ($offer->show_total ?? true) {
                $totalTable = $section->addTable([
                    'borderSize' => 0,
                    'borderColor' => 'FFFFFF',
                    'cellMargin' => 100, 'cellSpacing' => 0,
                    'width' => $pageW,
                    'unit' => TblWidth::TWIP,
                ]);
                $tRow = $totalTable->addRow(Converter::cmToTwip(1.2));
                $tRow->addCell(Converter::cmToTwip(13), ['bgColor' => $lightGreen])
                    ->addText('Łącznie netto', ['bold' => true, 'size' => 13, 'color' => '1A1A1A']);
                $tRow->addCell(Converter::cmToTwip(4), ['bgColor' => $lightGreen])
                    ->addText(
                        number_format($grandTotal, 2, ',', ' ').' zł',
                        ['bold' => true, 'size' => 13, 'color' => '1A1A1A'],
                        ['alignment' => Jc::RIGHT]
                    );

            }
            $section->addTextBreak(1);
        }

        // ── DELEGACJE ─────────────────────────────────────────────────────────
        $delegations = $offer->delegations ?? [];
        if (! empty($delegations)) {
            $addSectionHeader('Delegacje');

            // Szerokości: 4+4+1.5+1.5+1.5+1.5+3 = 17 cm
            $dColW = [
                Converter::cmToTwip(4),
                Converter::cmToTwip(4),
                Converter::cmToTwip(1.5),
                Converter::cmToTwip(1.5),
                Converter::cmToTwip(1.5),
                Converter::cmToTwip(1.5),
                Converter::cmToTwip(3),
            ];

            $dTable = $section->addTable([
                'borderSize' => 4,
                'borderColor' => 'E0E0E0',
                'cellMargin' => $design['cell_margin'], 'cellSpacing' => 0,
                'width' => $pageW,
                'unit' => TblWidth::TWIP,
                'columnWidths' => $dColW,
            ]);

            $dh = $dTable->addRow(Converter::cmToTwip(0.8));
            foreach ([
                ['Lokalizacja', $dColW[0]],
                ['Adres',       $dColW[1]],
                ['Km',          $dColW[2]],
                ['Wyjazdy',     $dColW[3]],
                ['Osoby',       $dColW[4]],
                ['Noclegi',     $dColW[5]],
                ['Koszt',       $dColW[6]],
            ] as $column => [$h, $w]) {
                $dh->addCell($w, ['bgColor' => $lightGreen])
                    ->addText($h, ['bold' => true, 'size' => 9, 'color' => '1A1A1A'], ['alignment' => $column === 6 ? Jc::RIGHT : ($column >= 2 ? Jc::CENTER : Jc::LEFT)]);
            }

            $delegTotal = 0;
            foreach ($delegations as $del) {
                $km = (int) ($del['km'] ?? 0);
                $wyj = (int) ($del['wyjazdy'] ?? 1);
                $os = (int) ($del['osoby'] ?? 1);
                $noc = (int) ($del['noce'] ?? 0);
                $sKm = (float) ($del['stawka_km'] ?? 1.10);
                $sNoc = (float) ($del['stawka_noc'] ?? 200);
                $koszt = $km * 2 * $wyj * $sKm + $noc * $os * $sNoc;
                $delegTotal += $koszt;

                $dr = $dTable->addRow();
                $dr->addCell($dColW[0])->addText($del['nazwa'] ?? '—', ['size' => 9]);
                $dr->addCell($dColW[1])->addText($del['adres'] ?? '—', ['size' => 9]);
                $dr->addCell($dColW[2])->addText($km.' km', ['size' => 9], ['alignment' => Jc::CENTER]);
                $dr->addCell($dColW[3])->addText((string) $wyj, ['size' => 9], ['alignment' => Jc::CENTER]);
                $dr->addCell($dColW[4])->addText((string) $os, ['size' => 9], ['alignment' => Jc::CENTER]);
                $dr->addCell($dColW[5])->addText((string) $noc, ['size' => 9], ['alignment' => Jc::CENTER]);
                $dr->addCell($dColW[6], ['bgColor' => 'F5F5F5'])
                    ->addText(number_format($koszt, 2, ',', ' ').' zł', ['bold' => true, 'size' => 9], ['alignment' => Jc::RIGHT]);
            }

            $section->addTextBreak(1);
        }

        foreach ($afterPriceSections as $textSection) {
            $addTextSection($textSection);
        }

        // ── STOPKA ───────────────────────────────────────────────────────────
        $signature = $this->offerContent->signatureFor($offer);
        $jobTitle = $this->offerContent->jobTitleFor($offer);
        if ($signature) {
            $section->addText($signature['name'], ['size' => 9], ['alignment' => Jc::RIGHT]);
        } elseif ($jobTitle) {
            $section->addText($offer->signatureUser?->name ?? $offer->assignedUser?->name ?? 'Przedstawiciel firmy', ['size' => 9], ['alignment' => Jc::RIGHT]);
        }
        if ($jobTitle) {
            $section->addText($jobTitle, ['size' => 9], ['alignment' => Jc::RIGHT]);
        }
        if ($signature) {
            $section->addImage($signature['bytes'], [
                'width' => max(1, (int) round($signature['width'] * 0.75)),
                'height' => max(1, (int) round($signature['height'] * 0.75)),
                'alignment' => Jc::RIGHT,
            ]);
        }
        if ($signature || $jobTitle) {
            $section->addText('Podpis i pieczęć', ['size' => 9, 'color' => '888888'], ['alignment' => Jc::RIGHT]);
        }

        $footer = $section->addFooter();
        $footerCompanyData = array_filter([
            $ownerName,
            trim(($companySettings?->address ?? '').', '.trim(($companySettings?->postcode ?? '').' '.($companySettings?->city ?? '')), ', '),
            $companySettings?->nip ? 'NIP: '.$companySettings->nip : null,
            $companySettings?->email,
        ]);
        $footer->addText(
            implode('  ·  ', $footerCompanyData),
            ['size' => 8, 'color' => '999999'],
            ['alignment' => Jc::CENTER]
        );
        $footer->addText(
            $offer->validityStatement().' Wszystkie ceny podano w kwotach netto.',
            ['size' => 8, 'color' => '999999', 'italic' => true],
            ['alignment' => Jc::CENTER]
        );

        // ── GENEROWANIE ──────────────────────────────────────────────────────
        $filename = $offer->documentFilename('docx');
        $tempPath = storage_path('app/temp/'.$filename);

        if (! is_dir(storage_path('app/temp'))) {
            mkdir(storage_path('app/temp'), 0755, true);
        }

        $writer = IOFactory::createWriter($phpWord, 'Word2007');
        $writer->save($tempPath);

        return response()->download($tempPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    public function updateUnitPrices(Request $request, Offer $offer): JsonResponse
    {
        $this->authorize('update', $offer);

        $offer->update(['show_unit_prices' => $request->boolean('show_unit_prices')]);

        return response()->json(['ok' => true]);
    }

    public function saveAsTemplate(Request $request, Offer $offer): RedirectResponse
    {
        $this->authorize('update', $offer);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        OfferSavedTemplate::create([
            'name' => $data['name'],
            'offer_id' => $offer->id,
            'content_subject' => $offer->content_subject,
            'content_scope' => $offer->content_scope,
            'content_deadline' => $offer->content_deadline,
            'content_payment' => $offer->content_payment,
            'price_sections' => $offer->price_sections,
            'created_by' => auth()->id(),
        ]);

        return redirect()->back()->with('success', 'Szablon został zapisany jako: '.$data['name']);
    }

    public function getDistance(Request $request): JsonResponse
    {
        abort_unless(app(AuditorAccessService::class)->hasFullAccess($request->user()), 403);

        $destination = null;

        if ($request->filled('destination')) {
            $raw = trim($request->input('destination'));
            if (empty($raw)) {
                return response()->json(['error' => 'Podaj adres lub miasto.'], 422);
            }
            $lower = strtolower($raw);
            $destination = (! str_contains($lower, 'polska') && ! str_contains($lower, 'poland'))
                ? $raw.', Polska'
                : $raw;

        } elseif ($request->filled('company_id')) {
            $request->validate(['company_id' => ['required', 'exists:companies,id']]);
            $company = Company::findOrFail($request->company_id);
            $parts = array_filter([$company->address, $company->city, 'Polska']);
            $destination = implode(', ', $parts);
            if (empty(trim(str_replace(['Polska', ',', ' '], '', $destination)))) {
                return response()->json(['error' => 'Firma nie ma uzupełnionego adresu.'], 422);
            }
        } else {
            return response()->json(['error' => 'Podaj adres lub ID firmy.'], 422);
        }

        $response = Http::get('https://maps.googleapis.com/maps/api/distancematrix/json', [
            'origins' => 'ul. Konarskiego 18C, 44-100 Gliwice, Polska',
            'destinations' => $destination,
            'mode' => 'driving',
            'language' => 'pl',
            'key' => config('services.google.maps_key'),
        ]);

        $json = $response->json();
        $status = $json['status'] ?? '';
        $elemStatus = $json['rows'][0]['elements'][0]['status'] ?? '';

        if ($status !== 'OK' || $elemStatus !== 'OK') {
            Log::error('Distance Matrix error', [
                'address_used' => $destination,
                'status' => $status,
                'element_status' => $elemStatus,
            ]);

            return response()->json([
                'error' => 'Nie udało się pobrać odległości dla: "'.$destination.'". Sprawdź wpisany adres.',
            ], 422);
        }

        $element = $json['rows'][0]['elements'][0];
        $km = round($element['distance']['value'] / 1000);
        $minutes = (int) round($element['duration']['value'] / 60);

        return response()->json([
            'km' => $km,
            'minutes' => $minutes,
            'address' => $destination,
        ]);
    }

    public function destroy(Offer $offer): RedirectResponse
    {
        $this->authorize('delete', $offer);

        $offer->delete();

        return redirect()->route('offers.index')
            ->with('success', 'Oferta '.$offer->offer_full_number.' została usunięta.');
    }

    public function aiAssist(Request $request): JsonResponse
    {
        abort_unless(app(AuditorAccessService::class)->hasFullAccess($request->user()), 403);

        $data = $request->validate([
            'field' => ['required', 'string', 'max:50'],
            'mode' => ['required', 'in:improve,generate_table'],
            'current' => ['nullable', 'string'],
            'offer_title' => ['nullable', 'string'],
            'company_name' => ['nullable', 'string'],
            'section_name' => ['nullable', 'string', 'max:255'],
            'table_request' => ['nullable', 'string', 'max:1000'],
        ]);

        $fieldLabels = [
            'content_subject' => 'Przedmiot oferty',
            'content_scope' => 'Zakres prac',
            'content_deadline' => 'Termin realizacji',
            'content_payment' => 'Warunki płatności',
        ];

        $label = $fieldLabels[$data['field']] ?? ($request->input('section_name') ?? 'Sekcja oferty');
        $title = $data['offer_title'] ?? 'oferta';
        $company = $data['company_name'] ?? 'klient';
        $current = preg_replace('/<br\s*\/?>/i', "\n", $data['current'] ?? '');
        $current = preg_replace('/<\/p>/i', "\n", $current);
        $current = preg_replace('/<\/li>/i', "\n", $current);
        $current = strip_tags($current);
        $current = trim($current);

        if ($data['mode'] === 'generate_table') {
            $tableRequest = trim($data['table_request'] ?? '');
            if ($tableRequest === '') {
                return response()->json(['error' => 'Opisz dane, które mają znaleźć się w tabeli.'], 422);
            }

            $prompt = "Jesteś asystentem przygotowującym profesjonalne oferty handlowe w branży audytów energetycznych i efektywności energetycznej.

Sekcja dokumentu: {$label}
Tytuł oferty: {$title}
Firma klienta: {$company}

Zadanie użytkownika:
{$tableRequest}

Utwórz czytelną, zwartą tabelę HTML do wklejenia do oferty.
- Zwróć wyłącznie jeden element <table> z <thead>, <tbody>, <tr>, <th> i <td>.
- Użyj od 2 do 6 kolumn i od 1 do 12 wierszy danych, zależnie od polecenia.
- Nie wymyślaj danych, cen, terminów ani parametrów. Gdy użytkownik nie podał konkretnej wartości, pozostaw komórkę pustą.
- Nie dodawaj żadnego tekstu przed ani po tabeli, markdownu ani komentarzy.";
        } else {
            $prompt = "Jesteś asystentem pomagającym pisać profesjonalne oferty handlowe w branży audytów energetycznych i efektywności energetycznej.

Sekcja dokumentu: {$label}
Tytuł oferty: {$title}
Firma klienta: {$company}

Tekst wpisany przez użytkownika (może zawierać skróty, literówki, niedokończone zdania):
{$current}

Twoje zadanie:
- Popraw błędy ortograficzne, gramatyczne i literówki (np. 'tygoss' → 'tydzień')
- Uzupełnij skrócone lub urwane zdania zachowując sens oryginału
- Zachowaj WSZYSTKIE informacje, liczby i okresy czasu które podał użytkownik
- NIE dodawaj nowych etapów, dat ani informacji których nie ma w tekście
- NIE zaczynaj od słów 'Przedmiot oferty', 'Zakres prac', 'Termin realizacji', 'Warunki płatności'

Formatowanie HTML:
- Jeśli tekst zawiera harmonogram, etapy lub listę punktów → użyj <ul><li>...</li></ul>
- Jeśli tekst to jeden lub kilka zdań → użyj <p>...</p>
- Dla sekcji 'Warunki płatności' możesz użyć <ul> dla poszczególnych warunków
- Zwróć TYLKO HTML, bez markdown, bez backtików, bez komentarzy";

        }

        $response = Http::withHeaders([
            'x-api-key' => config('services.anthropic.key'),
            'anthropic-version' => '2023-06-01',
            'content-type' => 'application/json',
        ])->post('https://api.anthropic.com/v1/messages', [
            'model' => 'claude-haiku-4-5-20251001',
            'max_tokens' => 4096,
            'messages' => [
                ['role' => 'user', 'content' => $prompt],
            ],
        ]);

        if (! $response->successful()) {
            return response()->json(['error' => 'Błąd API AI'], 500);
        }

        $content = $response->json('content.0.text') ?? '';
        $content = preg_replace('/^```[\w]*\n?/m', '', $content);
        $content = preg_replace('/```$/m', '', $content);
        $content = preg_replace('/<p>\s*<br\s*\/?>\s*<\/p>/i', '', $content);
        $content = preg_replace('/<p>\s*<\/p>/i', '', $content);
        $content = $this->offerContent->cleanHtml(trim($content));

        if ($data['mode'] === 'generate_table' && ! str_starts_with($content, '<table>')) {
            return response()->json(['error' => 'AI nie zwróciło poprawnej tabeli. Spróbuj opisać dane dokładniej.'], 422);
        }

        return response()->json(['html' => $content]);
    }

    public function clone(Request $request, Offer $offer): RedirectResponse
    {
        $this->authorize('update', $offer);

        $data = $request->validate([
            'mode' => ['required', 'in:offer,template'],
            'company_id' => ['nullable', 'exists:companies,id'],
        ]);

        $isTemplate = $data['mode'] === 'template';

        $newOffer = $offer->replicate(['signature_user_id', 'design_style']);
        $newOffer->offer_number = Offer::generateNumber($isTemplate);
        $newOffer->offer_full_number = $newOffer->offer_number;
        $newOffer->status = 'w_toku';
        $newOffer->valid_until = now()->addDays(Offer::DEFAULT_VALIDITY_DAYS)->toDateString();
        $newOffer->is_template = $isTemplate;
        $newOffer->created_by_id = auth()->id();
        $newOffer->kwota_netto = $offer->kwota_netto;
        if ($isTemplate) {
            $newOffer->company_id = null;
        } elseif ($data['company_id'] ?? false) {
            $newOffer->company_id = $data['company_id'];
        }
        $newOffer->save();

        if ($offer->offerDelegation) {
            $newDelegation = $offer->offerDelegation->replicate();
            $newDelegation->offer_id = $newOffer->id;
            $newDelegation->save();
        }

        $route = $isTemplate ? route('offers.edit', $newOffer) : route('offers.edit', $newOffer);

        return redirect($route)->with('success', $isTemplate ? 'Szablon został zapisany.' : 'Nowa oferta została utworzona.');
    }
}
