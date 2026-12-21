<?php

namespace App\Models;

use App\Models\Concerns\TracksDocumentStorage;
use App\Modules\Orders\Models\LegalOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class Document extends Model
{
    use TracksDocumentStorage;

    protected $fillable = [
        'company_id', 'offer_id', 'audit_id', 'project_id', 'project_document_folder_id', 'audit_document_folder_id', 'type',
        'legal_order_id', 'legal_stage', 'legal_version', 'legal_disk',
        'original_filename', 'stored_path', 'mime_type', 'size', 'uploaded_by', 'storage_owner_id',
        'contract_kind',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('legal_order_private', function ($query) {
            if (! request()->routeIs('orders.*') && Schema::hasColumn('documents', 'legal_order_id')) {
                $query->whereNull('documents.legal_order_id');
            }
        });
    }

    public function legalOrder(): BelongsTo
    {
        return $this->belongsTo(LegalOrder::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function isCompanyContract(): bool
    {
        return in_array($this->contract_kind, ['signed_upload', 'nda_draft'], true)
            && $this->project_id === null && $this->audit_id === null && $this->offer_id === null;
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function projectFolder(): BelongsTo
    {
        return $this->belongsTo(ProjectDocumentFolder::class, 'project_document_folder_id');
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class);
    }

    public function auditFolder(): BelongsTo
    {
        return $this->belongsTo(AuditDocumentFolder::class, 'audit_document_folder_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function auditorAccesses(): HasMany
    {
        return $this->hasMany(AuditorDocumentAccess::class);
    }

    public function userGrants(): HasMany
    {
        return $this->hasMany(DocumentUserGrant::class);
    }

    public function formattedSize(): string
    {
        return self::formatBytes((int) $this->size);
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return round($bytes / 1073741824, 1).' GB';
        }
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1).' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }

    public function displayFilename(): string
    {
        if ($this->type === 'offer_pdf' && $this->offer) {
            return $this->offer->documentFilename('pdf');
        }

        return $this->original_filename;
    }
}
