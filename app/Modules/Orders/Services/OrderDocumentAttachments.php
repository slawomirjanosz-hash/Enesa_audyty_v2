<?php

namespace App\Modules\Orders\Services;

use App\Models\User;
use App\Modules\DocumentEngine\Models\GeneratedDocumentVersion;
use App\Modules\DocumentEngine\Services\DocumentEngine;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class OrderDocumentAttachments
{
    public function validate(LegalOrder $order, array $ids, User $actor): array
    {
        $versions = [];
        foreach (array_unique($ids) as $id) {
            $version = GeneratedDocumentVersion::with('document')->findOrFail($id);
            abort_unless($version->document->subject_type === 'legal-order' && $version->document->subject_id === $order->id, 404);
            Gate::forUser($actor)->authorize('generated-documents.manage', $version->document);
            app(DocumentEngine::class)->bytes($version, 'pdf', true);
            $versions[] = $version;
        }

        return $versions;
    }

    public function files(OrderMessage $message): array
    {
        $files = [];
        foreach ($message->documentVersions as $version) {
            $actor = User::find($version->pivot->requested_by);
            abort_unless($actor && $actor->is_active, 403);
            $this->validate($message->order, [$version->id], $actor);
            $files[] = ['name' => Str::slug($version->document->title).'-v'.$version->number.'.pdf',
                'bytes' => app(DocumentEngine::class)->bytes($version, 'pdf', true)];
        }

        return $files;
    }
}
