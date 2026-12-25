<?php

namespace App\Modules\Orders\Services;

use App\Modules\DocumentEngine\Jobs\RenderDocumentVersion;
use App\Modules\DocumentEngine\Models\DocumentTemplate;
use App\Modules\DocumentEngine\Models\DocumentTemplateVersion;
use App\Modules\DocumentEngine\Models\GeneratedDocument;
use App\Modules\DocumentEngine\Services\DefaultTemplates;
use App\Modules\DocumentEngine\Services\DocumentEngine;
use App\Modules\DocumentEngine\Services\DocxTemplates;
use App\Modules\Orders\Models\LegalOrder;

class OrderDocumentEngine
{
    public function prepare(LegalOrder $order, array $data, int $actor, ?int $existing = null): array
    {
        app(DefaultTemplates::class)->install();
        $layout = $data['document_layout'] ?? null;
        $template = DocumentTemplate::where('key', ($layout['type'] ?? 'other') === 'letter' ? 'legal-letter' : 'legal-agreement')->firstOrFail()->versions()->firstOrFail();
        $payload = ['title' => $data['title'], 'date' => $layout['date_line'] ?? '',
            'sender' => $layout['sender_lines'] ?? [], 'addressee' => $layout['addressee_lines'] ?? [],
            'reference' => $layout['reference_lines'] ?? [], 'parties' => [], 'salutation' => $layout['salutation'] ?? '',
            'body' => [], 'signatures' => $layout['signature_lines'] ?? []];
        foreach ($layout['parties'] ?? [] as $party) {
            $payload['parties'][] = $party['role'].': '.implode(', ', $party['lines']);
        }
        foreach ($layout['sections'] ?? [] as $section) {
            if (filled($section['heading'])) {
                $payload['body'][] = $section['heading'];
            }
            $payload['body'] = array_merge($payload['body'], $section['paragraphs']);
        }
        if (! $layout) {
            $payload['body'] = preg_split('/\R\s*\R/u', $data['content'] ?? '', -1, PREG_SPLIT_NO_EMPTY);
        }
        if (isset($data['template_version_id'])) {
            $template = DocumentTemplateVersion::whereHas('template', fn ($q) => $q->where('active', true))->findOrFail($data['template_version_id']);
            $payload = $data['template_payload'];
        }
        $engine = app(DocumentEngine::class);
        $document = $existing ? GeneratedDocument::where('subject_type', 'legal-order')->where('subject_id', $order->id)->findOrFail($existing)
            : $engine->create('legal-order', $order->id, $data['title'], $actor);
        $version = $engine->revise($document, $template, $payload, $actor, $data['missing_fields'] ?? [], false);
        $temporary = tempnam(sys_get_temp_dir(), 'legal-draft-');
        try {
            app(DocxTemplates::class)->render($template, $version->payload, $temporary);
            $binary = file_get_contents($temporary);
        } finally {
            @unlink($temporary);
        }
        // The slow PDF conversion runs as a separate job after the AI job commits.
        RenderDocumentVersion::dispatch($version->id)->afterCommit();

        return ['document' => $document, 'version' => $version, 'binary' => $binary];
    }
}
