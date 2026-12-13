<?php

return [

    'heading' => 'Compressor',

    'used' => [
        'label' => 'Quota used',
        'description' => ':percent of :limit',
    ],

    'remaining' => [
        'label' => 'Quota remaining',
        'description' => 'API key: :key',
    ],

    'period' => [
        'label' => 'Quota period',
        'once' => 'One-time',
        'month' => 'Monthly',
        'once_description' => 'Given once, does not start again',
        'month_description' => 'Starts again every month',
        'resets_at' => 'Starts again on :date',
    ],

    'metered' => [
        'label' => 'Quota',
        'value' => 'Billed by usage',
        'description' => 'This account has no quota',
    ],

    'missing_key' => [
        'label' => 'API key',
        'value' => 'Not set',
        'description' => 'Add COMPRESSOR_API_KEY to the environment',
    ],

    'unavailable' => [
        'label' => 'Quota',
        'value' => 'Unavailable',
        'description' => 'The account could not be read from the Compressor API',
    ],

];
