<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectDocumentFolder extends Model
{
    protected $fillable = ['project_id', 'parent_id', 'name', 'created_by'];

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)->orderByDesc('created_at');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(ProjectDocumentShare::class)->latest();
    }

    public function userGrants(): HasMany
    {
        return $this->hasMany(DocumentUserGrant::class);
    }
}
