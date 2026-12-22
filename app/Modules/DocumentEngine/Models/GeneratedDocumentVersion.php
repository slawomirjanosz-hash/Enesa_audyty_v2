<?php

namespace App\Modules\DocumentEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeneratedDocumentVersion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'missing_fields' => 'array', 'approved_at' => 'datetime'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(GeneratedDocument::class, 'generated_document_id');
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplateVersion::class, 'document_template_version_id');
    }

    public function isApproved(): bool
    {
        return $this->status === 'ready' && $this->approved_at !== null && $this->approved_by !== null && empty($this->missing_fields);
    }
}
