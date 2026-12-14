<?php

return [

    'compress' => [
        'label' => 'Compress files',
        'confirmation' => 'The files of the selected records are compressed in the background and replaced by the smaller result.',
        'single' => [
            'label' => 'Compress',
            'confirmation' => 'The files of this record are compressed in the background and replaced by the smaller result.',
        ],
        'queued' => '{0} No files to compress|{1} 1 file queued for compression|[2,*] :count files queued for compression',
    ],

];
