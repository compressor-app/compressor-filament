<?php

declare(strict_types=1);

namespace Compressor\Filament;

use Closure;
use Compressor\Filament\Widgets\UsageWidget;
use Filament\Contracts\Plugin;
use Filament\Panel;

/**
 * Adds Compressor to a panel: $panel->plugin(CompressorPlugin::make()).
 */
class CompressorPlugin implements Plugin
{
    public const ID = 'compressor';

    protected bool $hasUsageWidget = true;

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
     * Who sees the usage widget: a boolean, or a closure that returns one.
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

    public function isAuthorized(): bool
    {
        return (bool) ($this->authorization instanceof Closure ? app()->call($this->authorization) : $this->authorization);
    }
}
