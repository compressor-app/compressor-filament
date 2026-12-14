<?php

return [

    'navigation' => 'Compressor',
    'title' => 'Compressor',
    'subheading' => 'Every file that was compressed, and what it saved.',

    'columns' => [
        'file' => 'File',
        'status' => 'Status',
        'before' => 'Before',
        'after' => 'Now',
        'saved' => 'Saved',
        'at' => 'Compressed',
    ],

    'status' => [
        'queued' => 'Compressing',
        'compressed' => 'Compressed',
        'unchanged' => 'Already small',
        'failed' => 'Failed',
        'restored' => 'Restored',
    ],

    'saved' => ':saved (:percent%)',

    'again' => 'Compress again',

    'empty' => [
        'heading' => 'Nothing compressed yet',
        'description' => 'Files show up here as soon as an upload field or an action compresses them.',
    ],

];
