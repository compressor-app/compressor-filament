<?php

return [

    'column' => 'Compression',

    'short' => [
        'compressed' => ':percent% smaller',
        'queued' => 'Compressing',
        'failed' => 'Failed',
        'unchanged' => 'Already small',
        'restored' => 'Restored',
        'none' => 'Not compressed',
    ],

    'text' => [
        'compressed' => '{1} Compressed: :before before, :after now. :saved saved (:percent% smaller).|[2,*] :count files compressed: :before before, :after now. :saved saved (:percent% smaller).',
        'queued' => '{1} Waiting to be compressed in the background.|[2,*] :count files are waiting to be compressed in the background.',
        'failed' => 'Could not be compressed: :error',
        'unknown_error' => 'the reason was not recorded.',
        'unchanged' => 'Compression could not make this file smaller, so it was left as it is.',
        'restored' => 'Restored to the original.',
    ],

    'notification' => [
        'title' => ':name compressed',
        'body' => ':before before, :after now: :percent% smaller.',
    ],

    'widget' => [
        'heading' => 'Compression savings',
        'saved' => [
            'label' => 'Saved',
            'description' => '{0} No files compressed yet|{1} :percent% smaller, in 1 file|[2,*] :percent% smaller, in :count files',
        ],
        'size' => [
            'label' => 'Size now',
            'description' => ':before before compression',
        ],
        'originals' => [
            'label' => 'Originals kept',
            'description' => 'These files can be restored',
            'off' => 'Originals are not kept',
        ],
        'off' => [
            'label' => 'Compression savings',
            'value' => 'Not recorded',
            'description' => 'Run "php artisan migrate" to create the history table',
        ],
    ],

];
