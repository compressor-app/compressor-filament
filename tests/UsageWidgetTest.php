<?php

declare(strict_types=1);

namespace Compressor\Filament\Tests;

use Compressor\Exception\ConnectionException;
use Compressor\Filament\Tests\Fixtures\AccountFake;
use Compressor\Filament\Widgets\UsageWidget;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;

class UsageWidgetTest extends TestCase
{
    public function test_it_shows_a_monthly_quota(): void
    {
        AccountFake::install(['limit' => 15_000_000_000, 'used' => 3_000_000_000, 'remaining' => 12_000_000_000, 'period' => 'month', 'resets_at' => null]);

        Livewire::test(UsageWidget::class)
            ->assertSeeInOrder(['Compressor', 'Quota used', '2.8 GB', '20% of 14.0 GB', 'Quota remaining', '11.2 GB', 'API key: Production', 'Quota period', 'Monthly', 'Starts again every month']);
    }

    public function test_it_shows_when_an_annual_plan_starts_its_next_month(): void
    {
        AccountFake::install(['limit' => 1000, 'used' => 0, 'remaining' => 1000, 'period' => 'month', 'resets_at' => 1798761600]);

        Livewire::test(UsageWidget::class)->assertSee('Starts again on January 1, 2027');
    }

    public function test_it_shows_a_one_time_quota(): void
    {
        AccountFake::install(['limit' => 200_000_000, 'used' => 200_000_000, 'remaining' => 0, 'period' => 'once', 'resets_at' => null]);

        Livewire::test(UsageWidget::class)
            ->assertSeeInOrder(['100% of 190.7 MB', '0 B', 'One-time', 'Given once, does not start again'])
            ->assertDontSee('Monthly');
    }

    public function test_it_shows_an_account_billed_by_usage(): void
    {
        AccountFake::install(null);

        Livewire::test(UsageWidget::class)
            ->assertSee('Billed by usage')
            ->assertDontSee('Quota used');
    }

    public function test_the_account_is_read_once_a_minute(): void
    {
        $fake = AccountFake::install(['limit' => 1000, 'used' => 0, 'remaining' => 1000, 'period' => 'month', 'resets_at' => null]);

        Livewire::test(UsageWidget::class)->assertSee('Quota used');
        Livewire::test(UsageWidget::class)->assertSee('Quota used');

        $this->assertSame(1, $fake->accountRequests);

        $this->travel(61)->seconds();

        Livewire::test(UsageWidget::class)->assertSee('Quota used');

        $this->assertSame(2, $fake->accountRequests);
    }

    public function test_without_an_api_key_it_says_so_and_asks_nothing(): void
    {
        Exceptions::fake();
        config(['compressor.key' => null]);

        $fake = AccountFake::install(['limit' => 1000, 'used' => 0, 'remaining' => 1000]);

        Livewire::test(UsageWidget::class)
            ->assertOk()
            ->assertSeeInOrder(['API key', 'Not set', 'Add COMPRESSOR_API_KEY to the environment'])
            ->assertDontSee('Quota used');

        $this->assertSame(0, $fake->accountRequests);

        Exceptions::assertNothingReported();
    }

    public function test_an_api_that_cannot_be_reached_is_reported_once_and_not_shown_as_an_error(): void
    {
        Exceptions::fake();

        $fake = AccountFake::install(new ConnectionException('Could not connect to the Compressor API.'));

        Livewire::test(UsageWidget::class)
            ->assertOk()
            ->assertSeeInOrder(['Unavailable', 'The account could not be read from the Compressor API']);

        Livewire::test(UsageWidget::class)->assertSee('Unavailable');

        $this->assertSame(1, $fake->accountRequests);

        Exceptions::assertReportedCount(1);
    }
}
