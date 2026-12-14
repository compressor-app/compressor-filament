<?php

declare(strict_types=1);

namespace Compressor\Filament;

use Closure;
use Compressor\Filament\Forms\UploadCompression;
use Compressor\Laravel\History;
use Filament\Facades\Filament;
use Filament\Forms\Components\BaseFileUpload;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class CompressorFilamentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'compressor-filament');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->langPath('vendor/compressor-filament'),
            ], 'compressor-filament-translations');
        }

        $this->registerCompressMacro();

        // A file queued or compressed from a panel with tenancy belongs to the tenant of that moment.
        $this->app->make(History::class)->resolveOwnerUsing(fn (): ?Model => Filament::getTenant());
    }

    /**
     * FileUpload::make('photo')->compress(): on every field that extends
     * BaseFileUpload.
     */
    protected function registerCompressMacro(): void
    {
        BaseFileUpload::macro('compress', function (array|Closure $options = [], bool|Closure $queue = true, bool|Closure $feedback = true): BaseFileUpload {
            // A macro runs bound to the field: $this is the field here, and its own callback can be read.
            /** @var BaseFileUpload $this */ // @phpstan-ignore varTag.nativeType
            return (new UploadCompression($options, $queue, $feedback))->attachTo($this, $this->saveUploadedFileUsing); // @phpstan-ignore property.protected
        });
    }
}
