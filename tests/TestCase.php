<?php

declare(strict_types=1);

namespace Compressor\Filament\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Compressor\Filament\CompressorFilamentServiceProvider;
use Compressor\Filament\CompressorPlugin;
use Compressor\Laravel\CompressorServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\Facades\Filament;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Panel;
use Filament\QueryBuilder\QueryBuilderServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            BladeIconsServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            BladeCaptureDirectiveServiceProvider::class,
            LivewireServiceProvider::class,
            SupportServiceProvider::class,
            ActionsServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            QueryBuilderServiceProvider::class,
            SchemasServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            CompressorServiceProvider::class,
            CompressorFilamentServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('compressor.key', 'test-key');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('filament.default_filesystem_disk', 'uploads');

        Filament::registerPanel(fn (): Panel => Panel::make()
            ->id('admin')
            ->path('admin')
            ->default()
            ->plugin($this->plugin()));
    }

    /**
     * Creates the table the Laravel package records compressions in.
     */
    protected function createHistoryTable(): void
    {
        (require __DIR__.'/../vendor/compressor-app/compressor-laravel/database/migrations/2026_12_14_000000_create_compressor_files_table.php')->up();
    }

    /**
     * The plugin as the panel of the test registers it.
     */
    protected function plugin(): CompressorPlugin
    {
        return CompressorPlugin::make();
    }
}
