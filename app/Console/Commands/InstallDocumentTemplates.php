<?php

namespace App\Console\Commands;

use App\Modules\DocumentEngine\Services\DefaultTemplates;
use Illuminate\Console\Command;

class InstallDocumentTemplates extends Command
{
    protected $signature = 'document-engine:install-templates';

    protected $description = 'Install editable initial DOCX templates without replacing existing versions';

    public function handle(DefaultTemplates $templates): int
    {
        $templates->install();
        $this->info('Szablony są dostępne.');

        return self::SUCCESS;
    }
}
