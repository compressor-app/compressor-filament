<?php

declare(strict_types=1);

namespace Compressor\Filament;

use Closure;
use Compressor\Filament\Pages\CompressionHistory;
use Compressor\Filament\Widgets\SavingsWidget;
use Compressor\Filament\Widgets\UsageWidget;
use Filament\Contracts\Plugin;
use Filament\Panel;
use UnitEnum;

/**
 * Adds Compressor to a panel: $panel->plugin(CompressorPlugin::make()).
 */
class CompressorPlugin implements Plugin
{
    public const ID = 'compressor';

    protected bool $hasUsageWidget = true;

    protected bool $hasSavingsWidget = true;

    protected bool $hasHistoryPage = true;

    protected bool $separatesTenants = true;

    protected string|UnitEnum|null $navigationGroup = null;

    protected ?int $navigationSort = null;

    protected bool|Closure $authorization = true;

    final public function __construct() {}

    public static function make(): static
    {
        return app(static::class);
    }

    /**
     * The plugin as it is registered in the current panel.
     */
    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(self::ID);

        return $plugin;
    }

    public function getId(): string
    {
        return self::ID;
    }

    public function register(Panel $panel): void
    {
        if ($this->hasUsageWidget) {
            $panel->widgets([UsageWidget::class]);
        }

        if ($this->hasSavingsWidget) {
            $panel->widgets([SavingsWidget::class]);
        }

        if ($this->hasHistoryPage) {
            $panel->pages([CompressionHistory::class]);
        }
    }

    public function boot(Panel $panel): void {}

    /**
     * Whether the usage widget is added to the dashboard of the panel.
     */
    public function usageWidget(bool $condition = true): static
    {
        $this->hasUsageWidget = $condition;

        return $this;
    }

    /**
     * Whether the dashboard of the panel shows what compression saved.
     */
    public function savingsWidget(bool $condition = true): static
    {
        $this->hasSavingsWidget = $condition;

        return $this;
    }

    /**
     * Whether the panel has the "Compressor" page: every compressed file,
     * what it saved, and a way to restore its original.
     */
    public function historyPage(bool $condition = true): static
    {
        $this->hasHistoryPage = $condition;

        return $this;
    }

    /**
     * In a panel with tenancy, every tenant sees and restores only the
     * files that were compressed from it. Pass false for one list of all
     * files, for example in a panel of your own staff.
     */
    public function separateTenants(bool $condition = true): static
    {
        $this->separatesTenants = $condition;

        return $this;
    }

    /**
     * The navigation group the "Compressor" page is listed in.
     */
    public function navigationGroup(string|UnitEnum|null $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    /**
     * Where the "Compressor" page stands in the navigation.
     */
    public function navigationSort(?int $sort): static
    {
        $this->navigationSort = $sort;

        return $this;
    }

    /**
     * Who sees the widgets and the page: a boolean, or a closure that returns one.
     * The closure is resolved through the container on every request.
     */
    public function authorize(bool|Closure $condition): static
    {
        $this->authorization = $condition;

        return $this;
    }

    public function hasUsageWidget(): bool
    {
        return $this->hasUsageWidget;
    }

    public function hasSavingsWidget(): bool
    {
        return $this->hasSavingsWidget;
    }

    public function hasHistoryPage(): bool
    {
        return $this->hasHistoryPage;
    }

    public function separatesTenants(): bool
    {
        return $this->separatesTenants;
    }

    public function getNavigationGroup(): string|UnitEnum|null
    {
        return $this->navigationGroup;
    }

    public function getNavigationSort(): ?int
    {
        return $this->navigationSort;
    }

    public function isAuthorized(): bool
    {
        return (bool) ($this->authorization instanceof Closure ? app()->call($this->authorization) : $this->authorization);
    }
}
