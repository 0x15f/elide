<?php

return [
    'sources' => ['app'],
    'output' => '.elide',
    'passes' => [
        'container', 'methods', 'controllers', 'routes', 'pipelines', 'events',
        'jobs', 'validators', 'resolution', 'graphs', 'eloquent', 'models',
        'serializers', 'helpers', 'facades', 'config', 'raw',
    ],
    'intrinsics' => [
        'framework.stock-helpers', 'graphs.stages', 'graphs.pure', 'graphs.instances',
        'http.middleware', 'rawdog.inline',
    ],
];
