<?php

declare(strict_types=1);

namespace Compressor\Filament\Tests;

use Compressor\Filament\CompressorPlugin;
use Compressor\Filament\Widgets\UsageWidget;
use Compressor\Laravel\Facades\Compressor;
use Illuminate\Contracts\Config\Repository;
use Livewire\Livewire;

class PluginAuthorizationTest extends TestCase
{
    protected function plugin(): CompressorPlugin
    {
        return CompressorPlugin::make()->authorize(fn (Repository $config): bool => (bool) $config->get('testing.may_see_usage'));
    }

    public function test_the_widget_is_hidden_from_those_who_may_not_see_it(): void
    {
        Compressor::fake();
        config(['testing.may_see_usage' => false]);

        $this->assertFalse(UsageWidget::canView());

        Livewire::test(UsageWidget::class)->assertForbidden();
    }

    public function test_the_closure_is_asked_on_every_request(): void
    {
        Compressor::fake();
        config(['testing.may_see_usage' => true]);

        $this->assertTrue(UsageWidget::canView());

        Livewire::test(UsageWidget::class)->assertOk()->assertSee('Quota used');
    }

    public function test_a_boolean_is_accepted_as_well(): void
    {
        $this->assertFalse(CompressorPlugin::make()->authorize(false)->isAuthorized());
        $this->assertTrue(CompressorPlugin::make()->authorize(true)->isAuthorized());
    }
}
