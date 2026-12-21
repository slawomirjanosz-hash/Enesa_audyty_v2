<?php

namespace App\Models\Concerns;

trait TracksDocumentStorage
{
    public function imagePreviewFormat(): ?string
    {
        if ($this->isPdf()) {
            return null;
        }

        $formats = ['jpg' => 'jpeg', 'jpeg' => 'jpeg', 'jfif' => 'jpeg', 'png' => 'png', 'gif' => 'gif', 'webp' => 'webp', 'bmp' => 'bmp', 'avif' => 'avif', 'ico' => 'ico', 'svg' => 'svg', 'tif' => 'tiff', 'tiff' => 'tiff', 'heic' => 'heic', 'heif' => 'heic'];
        foreach (['original_filename', 'name', 'stored_path'] as $key) {
            $extension = strtolower(pathinfo((string) $this->getAttribute($key), PATHINFO_EXTENSION));
            if (isset($formats[$extension])) {
                return $formats[$extension];
            }
        }

        return match (strtolower((string) $this->getAttribute('mime_type'))) {
            'image/jpeg' => 'jpeg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/bmp', 'image/x-ms-bmp' => 'bmp',
            'image/avif' => 'avif', 'image/svg+xml' => 'svg', 'image/x-icon', 'image/vnd.microsoft.icon' => 'ico', 'image/tiff' => 'tiff', 'image/heic', 'image/heif' => 'heic',
            default => null,
        };
    }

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
