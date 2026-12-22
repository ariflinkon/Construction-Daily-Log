<?php

return [
    'pages' => ['ensure_pages_exist' => false, 'paths' => [resource_path('js/pages')], 'extensions' => ['tsx']],
    'testing' => ['ensure_pages_exist' => (bool) env('INERTIA_CHECK_PAGES', true)],
];
