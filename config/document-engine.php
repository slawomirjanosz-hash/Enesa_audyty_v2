<?php

return [
    'home_route' => null,
    'home_label' => 'Pulpit',
    'disk' => env('DOCUMENT_ENGINE_DISK', env('ORDERS_DOCUMENT_DISK', 'local')),
    'libreoffice' => env('LIBREOFFICE_BINARY', 'libreoffice'),
    'timeout' => 60,
    'queue' => env('DOCUMENT_ENGINE_QUEUE', 'orders'),
];
