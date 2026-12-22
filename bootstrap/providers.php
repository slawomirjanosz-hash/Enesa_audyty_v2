<?php

use App\Modules\DocumentEngine\DocumentEngineServiceProvider;
use App\Modules\Orders\OrderServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    DocumentEngineServiceProvider::class,
    OrderServiceProvider::class,
];
