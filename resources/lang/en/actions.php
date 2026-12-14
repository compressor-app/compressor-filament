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

    'restore' => [
        'label' => 'Restore original',
        'bulk' => 'Restore originals',
        'confirmation' => 'The compressed file is replaced by the original that was kept. It can be compressed again afterwards.',
        'confirmation_bulk' => 'The selected files are replaced by the originals that were kept. Files without an original are left as they are.',
        'done' => '{0} No files restored|{1} 1 file restored to its original|[2,*] :count files restored to their originals',
    ],

];
