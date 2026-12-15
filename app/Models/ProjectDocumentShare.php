<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectDocumentShare extends Model
{
    public const ACCESS_LEVELS = ['view' => 'Tylko odczyt', 'upload' => 'Odczyt i edycja'];

    protected $fillable = ['project_document_folder_id', 'access_level', 'expires_at', 'active', 'created_by'];

    protected $casts = ['expires_at' => 'datetime', 'active' => 'boolean'];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(ProjectDocumentFolder::class, 'project_document_folder_id');
    }

    public function isAvailable(): bool
    {
        return $this->active && (! $this->expires_at || $this->expires_at->isFuture())
            && $this->folder?->project !== null && $this->created_by !== null
            && User::whereKey($this->created_by)->exists();
    }

    public function allowsUpload(): bool
    {
        return $this->access_level === 'upload';
    }

    public function accessLabel(): string
    {
        return self::ACCESS_LEVELS[$this->access_level] ?? self::ACCESS_LEVELS['view'];
    }
}
