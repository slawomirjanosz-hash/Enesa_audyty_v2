<?php

namespace App\Modules\DocumentEngine;

use Illuminate\Support\ServiceProvider;

class DocumentEngineServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes.php');
        $this->loadViewsFrom(__DIR__.'/views', 'document-engine');
    }
}
