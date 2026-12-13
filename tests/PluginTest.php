<?php

declare(strict_types=1);

namespace Compressor\Filament\Tests;

use Compressor\Filament\CompressorPlugin;
use Compressor\Filament\Widgets\UsageWidget;
use Compressor\Laravel\Facades\Compressor;
use Filament\Facades\Filament;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\FileUpload;
use Livewire\Livewire;

class PluginTest extends TestCase
{
    public function test_the_plugin_is_registered_in_the_panel_with_its_widget(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue($panel->hasPlugin('compressor'));
        $this->assertSame($panel->getPlugin('compressor'), CompressorPlugin::get());
        $this->assertContains(UsageWidget::class, $panel->getWidgets());
        $this->assertTrue(UsageWidget::canView());
    }

    public function test_the_widget_is_shown_to_those_who_may_see_it(): void
    {
        Compressor::fake();

        Livewire::test(UsageWidget::class)->assertOk()->assertSee('Quota used');
    }

    public function test_compress_is_available_on_upload_fields(): void
    {
        $this->assertTrue(BaseFileUpload::hasMacro('compress'));
        $this->assertTrue(FileUpload::hasMacro('compress'));
        $this->assertInstanceOf(FileUpload::class, FileUpload::make('photo')->compress());
    }
}
