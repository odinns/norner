<?php

declare(strict_types=1);

return [
    'sources' => [
        'chatgpt' => [
            'importer_key' => 'chatgpt',
            'access_modes' => [
                'archive',
                'local-path',
            ],
        ],
        'codex' => [
            'importer_key' => 'codex',
            'access_modes' => [
                'local-path',
            ],
        ],
        'claude' => [
            'importer_key' => 'claude',
            'access_modes' => [
                'local-path',
            ],
        ],
        'apple-messages' => [
            'importer_key' => 'apple-messages',
            'access_modes' => [
                'archive',
                'local-path',
            ],
        ],
        'contacts' => [
            'importer_key' => 'contacts',
            'access_modes' => [
                'database',
            ],
        ],
        'facebook' => [
            'importer_key' => 'facebook',
            'access_modes' => [
                'local-path',
            ],
        ],
        'twitter' => [
            'importer_key' => 'twitter',
            'access_modes' => [
                'local-path',
            ],
        ],
        'linkedin' => [
            'importer_key' => 'linkedin',
            'access_modes' => [
                'local-path',
            ],
        ],
        'fidonet' => [
            'importer_key' => 'fidonet',
            'access_modes' => [
                'database',
            ],
        ],
        'gmail' => [
            'importer_key' => 'gmail',
            'access_modes' => [
                'api',
            ],
        ],
        'instagram' => [
            'importer_key' => 'instagram',
            'access_modes' => [
                'local-path',
            ],
        ],
        'apple-health' => [
            'importer_key' => 'apple-health',
            'access_modes' => [
                'archive',
                'local-path',
            ],
        ],
        'spotify' => [
            'importer_key' => 'spotify',
            'access_modes' => [
                'archive',
                'local-path',
            ],
        ],
        'media-collection' => [
            'importer_key' => 'media-collection',
            'access_modes' => [
                'database',
                'db-connection',
            ],
        ],
        'wayback' => [
            'importer_key' => 'wayback',
            'access_modes' => [
                'web-api',
            ],
        ],
    ],
];
