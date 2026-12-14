<?php

declare(strict_types=1);

namespace Compressor\Filament\Pages;

use BackedEnum;
use Compressor\Filament\CompressorPlugin;
use Compressor\Filament\Savings;
use Compressor\Filament\Tenancy;
use Compressor\Filament\Widgets\SavingsWidget;
use Compressor\Filament\Widgets\UsageWidget;
use Compressor\Laravel\Compressor;
use Compressor\Laravel\History;
use Compressor\Laravel\Models\Compression;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Every file that was compressed: what it saved, what is waiting, what
 * failed, and a way back to the original.
 */
class CompressionHistory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'compressor';

    public static function canAccess(): bool
    {
        $plugin = self::plugin();

        return ($plugin === null || ($plugin->hasHistoryPage() && $plugin->isAuthorized()))
            && app(History::class)->enabled();
    }

    public static function getNavigationLabel(): string
    {
        return __('compressor-filament::history.navigation');
    }

    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return Heroicon::OutlinedArrowsPointingIn;
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return self::plugin()?->getNavigationGroup();
    }

    public static function getNavigationSort(): ?int
    {
        return self::plugin()?->getNavigationSort();
    }

    public function getTitle(): string|Htmlable
    {
        return __('compressor-filament::history.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('compressor-filament::history.subheading');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Compression::query()->when(
                Tenancy::current(),
                fn (Builder $query, Model $tenant) => $query->ownedBy($tenant),
            ))
            ->defaultSort('updated_at', 'desc')
            ->poll('10s')
            ->columns([
                TextColumn::make('path')
                    ->label(__('compressor-filament::history.columns.file'))
                    ->formatStateUsing(fn (Compression $record): string => $record->name())
                    ->description(fn (Compression $record): string => $record->disk.': '.$record->path)
                    ->searchable()
                    ->sortable(),

                TextColumn::make('status')
                    ->label(__('compressor-filament::history.columns.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __('compressor-filament::history.status.'.$state))
                    ->color(fn (string $state): string => Savings::statusColor($state))
                    ->tooltip(fn (Compression $record): ?string => $record->error),

                TextColumn::make('original_size')
                    ->label(__('compressor-filament::history.columns.before'))
                    ->formatStateUsing(fn (?int $state): string => UsageWidget::size((int) $state))
                    ->placeholder('-')
                    ->sortable(),

                TextColumn::make('size')
                    ->label(__('compressor-filament::history.columns.after'))
                    ->formatStateUsing(fn (?int $state): string => UsageWidget::size((int) $state))
                    ->placeholder('-')
                    ->sortable(),

                TextColumn::make('saved')
                    ->label(__('compressor-filament::history.columns.saved'))
                    ->formatStateUsing(fn (Compression $record): string => $record->saved > 0
                        ? __('compressor-filament::history.saved', ['saved' => UsageWidget::size($record->saved), 'percent' => $record->percent()])
                        : '-')
                    ->color(fn (Compression $record): string => $record->saved > 0 ? 'success' : 'gray')
                    ->weight(fn (Compression $record): string => $record->saved > 0 ? 'bold' : 'normal')
                    ->sortable(),

                TextColumn::make('compressed_at')
                    ->label(__('compressor-filament::history.columns.at'))
                    ->since()
                    ->placeholder('-')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('compressor-filament::history.columns.status'))
                    ->options(collect([Compression::COMPRESSED, Compression::QUEUED, Compression::FAILED, Compression::UNCHANGED, Compression::RESTORED])
                        ->mapWithKeys(fn (string $status): array => [$status => __('compressor-filament::history.status.'.$status)])
                        ->all()),
            ])
            ->recordActions([
                Action::make('restore')
                    ->label(__('compressor-filament::actions.restore.label'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription(__('compressor-filament::actions.restore.confirmation'))
                    ->visible(fn (Compression $record): bool => $record->hasOriginal())
                    ->action(fn (Compression $record) => $this->restore(collect([$record]))),

                Action::make('again')
                    ->label(__('compressor-filament::history.again'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (Compression $record): bool => in_array($record->status, [Compression::FAILED, Compression::RESTORED], true))
                    ->action(function (Compression $record): void {
                        if (! Tenancy::allows($record)) {
                            return;
                        }

                        app(Compressor::class)->disk($record->disk)->queue($record->path);

                        Notification::make()->success()
                            ->title(trans_choice('compressor-filament::actions.compress.queued', 1, ['count' => 1]))
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('restoreSelected')
                    ->label(__('compressor-filament::actions.restore.bulk'))
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->requiresConfirmation()
                    ->modalDescription(__('compressor-filament::actions.restore.confirmation_bulk'))
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records) => $this->restore($records)),
            ])
            ->emptyStateIcon(Heroicon::OutlinedArrowsPointingIn)
            ->emptyStateHeading(__('compressor-filament::history.empty.heading'))
            ->emptyStateDescription(__('compressor-filament::history.empty.description'));
    }

    /**
     * @return array<class-string>
     */
    protected function getHeaderWidgets(): array
    {
        return [SavingsWidget::class];
    }

    /**
     * @param  Collection<int, Compression>  $records
     */
    protected function restore(Collection $records): void
    {
        $history = app(History::class);

        $restored = $records
            ->filter(fn (Compression $record): bool => Tenancy::allows($record) && $history->restore($record))
            ->count();

        Notification::make()
            ->{$restored > 0 ? 'success' : 'warning'}()
            ->title(trans_choice('compressor-filament::actions.restore.done', $restored, ['count' => $restored]))
            ->send();
    }

    protected static function plugin(): ?CompressorPlugin
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        if ($panel === null || ! $panel->hasPlugin(CompressorPlugin::ID)) {
            return null;
        }

        $plugin = $panel->getPlugin(CompressorPlugin::ID);

        return $plugin instanceof CompressorPlugin ? $plugin : null;
    }
}
