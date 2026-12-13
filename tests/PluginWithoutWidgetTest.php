<?php

declare(strict_types=1);

namespace Compressor\Filament\Tests;

use Compressor\Filament\CompressorPlugin;
use Compressor\Filament\Widgets\UsageWidget;
use Filament\Facades\Filament;

class PluginWithoutWidgetTest extends TestCase
{
    protected function plugin(): CompressorPlugin
    {
        return CompressorPlugin::make()->usageWidget(false);
    }

    public function test_the_widget_can_be_turned_off(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue($panel->hasPlugin('compressor'));
        $this->assertFalse(CompressorPlugin::get()->hasUsageWidget());
        $this->assertNotContains(UsageWidget::class, $panel->getWidgets());
    }
}
