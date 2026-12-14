<?php

declare(strict_types=1);

namespace Compressor\Filament\Actions;

use Compressor\Filament\Actions\Concerns\QueuesCompression;
use Filament\Actions\BulkAction;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Queues compression for the files of the selected records:
 * CompressBulkAction::make()->attribute('photo')->disk('s3').
 */
class CompressBulkAction extends BulkAction
{
    use QueuesCompression;

    public static function getDefaultName(): ?string
    {
        return 'compress';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('compressor-filament::actions.compress.label'));

        $this->icon(Heroicon::OutlinedArrowsPointingIn);

        $this->requiresConfirmation();

        $this->modalDescription(__('compressor-filament::actions.compress.confirmation'));

        $this->successNotificationTitle(fn (): string => trans_choice(
            'compressor-filament::actions.compress.queued',
            $this->queuedFilesCount,
            ['count' => $this->queuedFilesCount],
        ));

        $this->action(function (Collection|LazyCollection $records): void {
            $this->queuedFilesCount = $this->queue($records);

            $this->success();
        });

        $this->deselectRecordsAfterCompletion();
    }
}
