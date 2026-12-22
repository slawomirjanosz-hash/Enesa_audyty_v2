<?php

namespace App\Modules\DocumentEngine\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GeneratedDocument extends Model
{
    protected $guarded = ['id'];

    public function versions(): HasMany
    {
        return $this->hasMany(GeneratedDocumentVersion::class)->orderByDesc('number');
    }
}
