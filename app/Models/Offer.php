<?php

namespace App\Models;

use App\Support\OfferDesign;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class Offer extends Model
{
    use SoftDeletes;

    public const DEFAULT_VALIDITY_DAYS = 30;

    public function effectiveValidUntil(): Carbon
    {
        $issued = ($this->created_at ?? now())->copy()->startOfDay();
        $until = $this->valid_until;

        return $until && $until->gte($issued) ? $until : $issued->addDays(self::DEFAULT_VALIDITY_DAYS);
    }

    public function validityStatement(): string
    {
        $issued = ($this->created_at ?? now())->copy()->startOfDay();
        $until = $this->effectiveValidUntil();
        $date = $until->format('d.m.Y');

        return $until->isSameDay($issued->addDays(self::DEFAULT_VALIDITY_DAYS))
            ? 'Oferta ważna 30 dni od daty wystawienia (do '.$date.').'
            : 'Oferta ważna do dnia '.$date.'.';
    }

    protected $fillable = [
        'offer_number',
        'offer_slug',
        'offer_full_number',
        'offer_title',
        'status',
        'won_as',
        'company_id',
        'assigned_user_id',
        'signature_user_id',
        'show_job_title',
        'created_by_id',
        'offer_template_version_id',
        'offer_request_id',
        'crm_opportunity_id',
        'kwota_netto',
        'valid_until',
        'notes',
        'additional_description',
        'content_subject',
        'content_scope',
        'content_deadline',
        'content_payment',
        'show_unit_prices',
        'show_total',
        'price_sections',
        'text_sections',
        'delegations',
        'is_template',
    ];

    protected $casts = [
        'kwota_netto' => 'decimal:2',
        'valid_until' => 'date',
        'show_unit_prices' => 'boolean',
        'show_total' => 'boolean',
        'show_job_title' => 'boolean',
        'price_sections' => 'array',
        'text_sections' => 'array',
        'delegations' => 'array',
        'is_template' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Offer $offer): void {
            $offer->design_style = OfferDesign::key(CompanySettings::query()->value('offer_design_style'));
        });
        static::saving(function (Offer $offer): void {
            if ($offer->isDirty('status')) {
                $offer->archived_from_status = $offer->exists && $offer->status === 'zarchiwizowana'
                    ? $offer->getOriginal('status')
                    : null;
            }
        });
    }

    public function designStyle(): string
    {
        return OfferDesign::key($this->design_style);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'offer_members');
    }

    public function signatureUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signature_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function offerTemplateVersion(): BelongsTo
    {
        return $this->belongsTo(OfferTemplateVersion::class);
    }

    public function offerRequest(): BelongsTo
    {
        return $this->belongsTo(OfferRequest::class);
    }

    public function crmOpportunity(): BelongsTo
    {
        return $this->belongsTo(CrmOpportunity::class);
    }

    public function offerDelegation(): HasOne
    {
        return $this->hasOne(OfferDelegation::class);
    }

    public function offerMessages(): HasMany
    {
        return $this->hasMany(OfferMessage::class);
    }

    public function fullNumber(): string
    {
        return $this->offer_full_number
            ?? ($this->offer_number.($this->offer_slug ? '_'.$this->offer_slug : ''));
    }

    public function documentFilename(string $extension = 'pdf'): string
    {
        $safeNumber = trim((string) preg_replace(
            '/[^A-Za-z0-9_-]+/',
            '_',
            Str::ascii($this->fullNumber())
        ), '_');
        $safeTitle = trim((string) preg_replace(
            '/[^A-Za-z0-9_-]+/',
            '_',
            Str::ascii($this->offer_title ?: 'bez_nazwy')
        ), '_');
        $safeTitle = Str::limit($safeTitle, 100, '');

        return 'Oferta_'.$safeNumber.'_'.$safeTitle.'.'.ltrim($extension, '.');
    }

    public static function generateNumber(bool $isTemplate = false): string
    {
        $now = now();
        $prefix = $isTemplate ? 'SZ' : 'OF';
        $companyShortName = CompanySettings::query()->first()?->offerShortName() ?? 'FI';
        $maxSeq = static::withTrashed()
            ->where('is_template', $isTemplate)
            ->pluck('offer_number')
            ->map(function (string $num): int {
                return preg_match('/_(\d{1,9})$/D', $num, $match) ? (int) $match[1] : 0;
            })
            ->max() ?? 0;

        $seq = str_pad($maxSeq + 1, 3, '0', STR_PAD_LEFT);

        return $prefix.'_'.$companyShortName.'_'.$now->format('Ymd').'_'.$seq;
    }
}
