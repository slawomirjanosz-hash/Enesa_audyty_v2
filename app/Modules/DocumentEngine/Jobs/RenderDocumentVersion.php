<?php

namespace App\Modules\DocumentEngine\Jobs;

use App\Models\User;
use App\Modules\DocumentEngine\Models\GeneratedDocumentVersion;
use App\Modules\DocumentEngine\Services\DocumentEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Gate;

class RenderDocumentVersion implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public bool $failOnTimeout = true;

    public function __construct(public int $versionId)
    {
        $this->onQueue(config('document-engine.queue'));
    }

    public function handle(DocumentEngine $engine): void
    {
        $version = GeneratedDocumentVersion::findOrFail($this->versionId);
        $user = User::find($version->created_by);
        if (! $user || ! $user->is_active || Gate::forUser($user)->denies('generated-documents.view', $version->document)) {
            $version->update(['status' => 'failed', 'error' => 'Dostęp do sprawy uległ zmianie.']);

            return;
        }
        $engine->render($version);
    }

    public function failed(?\Throwable $exception): void
    {
        GeneratedDocumentVersion::whereKey($this->versionId)->whereIn('status', ['queued', 'rendering'])
            ->update(['status' => 'failed', 'error' => 'Generowanie przerwano. Przygotuj kolejną wersję.']);
    }
}
