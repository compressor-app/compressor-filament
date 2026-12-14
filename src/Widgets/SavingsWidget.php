<?php

declare(strict_types=1);

namespace Compressor\Filament\Widgets;

use Compressor\Filament\CompressorPlugin;
use Compressor\Filament\Tenancy;
use Compressor\Laravel\History;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * What compression saved in this application so far.
 */
class SavingsWidget extends StatsOverviewWidget
{
    public static function canView(): bool
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        if ($panel === null || ! $panel->hasPlugin(CompressorPlugin::ID)) {
            return true;
        }

        $plugin = $panel->getPlugin(CompressorPlugin::ID);

        return ! $plugin instanceof CompressorPlugin || $plugin->isAuthorized();
    }

    protected function getHeading(): ?string
    {
        return __('compressor-filament::savings.widget.heading');
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $history = app(History::class);

        if (! $history->enabled()) {
            return [
                Stat::make(__('compressor-filament::savings.widget.off.label'), __('compressor-filament::savings.widget.off.value'))
                    ->description(__('compressor-filament::savings.widget.off.description'))
                    ->color('warning'),
            ];
        }

        $totals = $history->totals(Tenancy::current());

        return [
            Stat::make(__('compressor-filament::savings.widget.saved.label'), UsageWidget::size($totals['saved']))
                ->description(trans_choice('compressor-filament::savings.widget.saved.description', $totals['files'], [
                    'count' => $totals['files'],
                    'percent' => $totals['percent'],
                ]))
                ->descriptionIcon(Heroicon::OutlinedArrowTrendingDown)
                ->color('success'),

            Stat::make(__('compressor-filament::savings.widget.size.label'), UsageWidget::size($totals['after']))
                ->description(__('compressor-filament::savings.widget.size.description', ['before' => UsageWidget::size($totals['before'])])),

            Stat::make(__('compressor-filament::savings.widget.originals.label'), (string) $totals['originals'])
                ->description(__('compressor-filament::savings.widget.originals.'.($history->keepsOriginals() ? 'description' : 'off'))),
        ];
    }
}
