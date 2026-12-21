<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AuditDocumentFolder extends Model
{
    protected $fillable = ['audit_id', 'parent_id', 'name', 'created_by'];

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'audit_document_folder_id');
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class);
    }

    public function userGrants(): HasMany
    {
        return $this->hasMany(DocumentUserGrant::class);
    }
}
