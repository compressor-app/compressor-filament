<?php

declare(strict_types=1);

namespace Compressor\Filament\Widgets;

use Compressor\Filament\CompressorPlugin;
use Compressor\Laravel\Compressor;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Number;
use Throwable;

/**
 * The quota of the Compressor account behind the API key: used, remaining,
 * and whether it is given once or every month.
 */
class UsageWidget extends StatsOverviewWidget
{
    /** Seconds the answer of the API is kept, failures included. */
    protected const CACHE_SECONDS = 60;

    /** Seconds the dashboard waits for the API. */
    protected const TIMEOUT = 5;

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
        return __('compressor-filament::widget.heading');
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        if (blank(config('compressor.key'))) {
            return [$this->notice('missing_key')];
        }

        $account = $this->account();

        if ($account === null) {
            return [$this->notice('unavailable')];
        }

        $quota = $account['quota'] ?? null;

        if (! is_array($quota)) {
            return [$this->notice('metered')];
        }

        $limit = (int) ($quota['limit'] ?? 0);
        $used = (int) ($quota['used'] ?? 0);
        $remaining = (int) ($quota['remaining'] ?? 0);

        return [
            Stat::make(__('compressor-filament::widget.used.label'), self::size($used))
                ->description(__('compressor-filament::widget.used.description', [
                    'limit' => self::size($limit),
                    'percent' => Number::percentage($limit > 0 ? min(100, $used / $limit * 100) : 0, 0),
                ])),
            Stat::make(__('compressor-filament::widget.remaining.label'), self::size($remaining))
                ->description(__('compressor-filament::widget.remaining.description', [
                    'key' => (string) ($account['key']['name'] ?? ''),
                ]))
                ->color($remaining > 0 ? 'success' : 'danger'),
            $this->period($quota),
        ];
    }

    /**
     * Whether the quota is given once or starts again every month.
     *
     * @param  array<string, mixed>  $quota
     */
    protected function period(array $quota): Stat
    {
        $once = ($quota['period'] ?? 'month') === 'once';
        $resetsAt = $quota['resets_at'] ?? null;

        return Stat::make(
            __('compressor-filament::widget.period.label'),
            __('compressor-filament::widget.period.'.($once ? 'once' : 'month')),
        )->description(match (true) {
            $once => __('compressor-filament::widget.period.once_description'),
            is_numeric($resetsAt) => __('compressor-filament::widget.period.resets_at', [
                'date' => Carbon::createFromTimestamp((int) $resetsAt)->isoFormat('LL'),
            ]),
            default => __('compressor-filament::widget.period.month_description'),
        });
    }

    /**
     * A number of bytes the way the Compressor dashboard writes it: in
     * decimal units, so that a quota of 200 MB reads "200 MB".
     */
    public static function size(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = (float) max(0, $bytes);
        $unit = 0;

        while ($value >= 1000 && $unit < count($units) - 1) {
            $value /= 1000;
            $unit++;
        }

        $number = number_format($value, $unit === 0 ? 0 : 1);

        return (str_ends_with($number, '.0') ? substr($number, 0, -2) : $number).' '.$units[$unit];
    }

    protected function notice(string $key): Stat
    {
        return Stat::make(
            __('compressor-filament::widget.'.$key.'.label'),
            __('compressor-filament::widget.'.$key.'.value'),
        )->description(__('compressor-filament::widget.'.$key.'.description'));
    }

    /**
     * The account as the API returned it, or null when it could not be read.
     * A failure is reported once and cached as well, so that an API that is
     * down does not slow down every load of the dashboard.
     *
     * @return array<string, mixed>|null
     */
    protected function account(): ?array
    {
        $key = 'compressor-filament:account:'.hash('sha256', (string) config('compressor.key'));

        $account = Cache::remember($key, static::CACHE_SECONDS, function (): array|false {
            try {
                return app(Compressor::class)->client()->account->get([
                    'timeout' => static::TIMEOUT,
                    'maxRetries' => 0,
                ])->raw;
            } catch (Throwable $exception) {
                report($exception);

                return false;
            }
        });

        return is_array($account) ? $account : null;
    }
}
