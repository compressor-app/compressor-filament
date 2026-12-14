<?php

declare(strict_types=1);

namespace Compressor\Filament\Actions;

use Compressor\Filament\Actions\Concerns\LocatesFiles;
use Compressor\Filament\Savings;
use Compressor\Filament\Tenancy;
use Compressor\Laravel\History;
use Compressor\Laravel\Models\Compression;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * Puts the compressed files of one record back to the originals that were
 * kept: RestoreAction::make()->attribute('photo')->disk('s3'). It only
 * shows on records that have an original to restore.
 */
class RestoreAction extends Action
{
    use LocatesFiles;

    protected int $restoredFilesCount = 0;

    public static function getDefaultName(): ?string
    {
        return 'restoreOriginal';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('compressor-filament::actions.restore.label'));

        $this->icon(Heroicon::OutlinedArrowUturnLeft);

        $this->color('gray');

        $this->requiresConfirmation();

        $this->modalDescription(__('compressor-filament::actions.restore.confirmation'));

        $this->visible(fn (Model $record): bool => Savings::of($this->getDiskName(), $this->paths($record))->originals > 0);

        $this->successNotificationTitle(fn (): string => trans_choice(
            'compressor-filament::actions.restore.done',
            $this->restoredFilesCount,
            ['count' => $this->restoredFilesCount],
        ));

        $this->action(function (Model $record): void {
            $history = app(History::class);

            $this->restoredFilesCount = count(array_filter(
                $history->findMany($this->getDiskName(), $this->paths($record)),
                fn (Compression $file): bool => Tenancy::allows($file) && $history->restore($file),
            ));

            $this->success();
        });
    }
}
