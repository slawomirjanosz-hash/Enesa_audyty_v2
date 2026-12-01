<?php

namespace App\Models\Concerns;

trait TracksDocumentStorage
{
    public function isPdf(): bool
    {
        $attributes = $this->getAttributes();

        return strtolower((string) ($attributes['mime_type'] ?? '')) === 'application/pdf'
            || collect(['original_filename', 'name', 'stored_path'])->contains(fn ($key) => strtolower(pathinfo((string) ($attributes[$key] ?? ''), PATHINFO_EXTENSION)) === 'pdf');
    }

    public function save(array $options = [])
    {
        // Keep attribution for usage reporting, without imposing a per-user quota.
        if (! $this->getAttribute('storage_owner_id')) {
            $this->setAttribute('storage_owner_id', $this->uploaded_by ?? auth()->id());
        }

        return parent::save($options);
    }
}
