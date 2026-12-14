<?php

declare(strict_types=1);

namespace Compressor\Filament\Actions;

use Compressor\Filament\Actions\Concerns\QueuesCompression;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * Queues compression for the files of one record, in the row of a table or
 * the header of a page: CompressAction::make()->attribute('photo')->disk('s3').
 */
class CompressAction extends Action
{
    use QueuesCompression;

    public static function getDefaultName(): ?string
    {
        return 'compress';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('compressor-filament::actions.compress.single.label'));

        $this->icon(Heroicon::OutlinedArrowsPointingIn);

        $this->requiresConfirmation();

        $this->modalDescription(__('compressor-filament::actions.compress.single.confirmation'));

        $this->successNotificationTitle(fn (): string => trans_choice(
            'compressor-filament::actions.compress.queued',
            $this->queuedFilesCount,
            ['count' => $this->queuedFilesCount],
        ));

        $this->action(function (Model $record): void {
            $this->queuedFilesCount = $this->queue([$record]);

            $this->success();
        });
    }
}
