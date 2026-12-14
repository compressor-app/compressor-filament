<?php

declare(strict_types=1);

namespace Compressor\Filament\Tests;

use Compressor\Exception\InternalServerException;
use Compressor\Filament\Actions\RestoreAction;
use Compressor\Filament\Pages\CompressionHistory;
use Compressor\Filament\Tables\Columns\SavingsColumn;
use Compressor\Filament\Tests\Fixtures\Photo;
use Compressor\Filament\Tests\Fixtures\PhotosTable;
use Compressor\Filament\Tests\Fixtures\UploadForm;
use Compressor\Filament\Widgets\SavingsWidget;
use Compressor\Laravel\Facades\Compressor;
use Compressor\Laravel\History;
use Compressor\Laravel\Jobs\CompressFile;
use Compressor\Laravel\Models\Compression;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class SavingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('uploads');
        Storage::fake('local');

        $this->createHistoryTable();

        PhotosTable::$action = PhotosTable::$recordAction = PhotosTable::$column = null;

        Schema::create('photos', function (Blueprint $table): void {
            $table->id();
            $table->string('path')->nullable();
            $table->json('gallery')->nullable();
        });
    }

    public function test_the_widget_shows_what_compression_saved(): void
    {
        $this->compressed('a.jpg', 1000, 400);
        $this->compressed('b.jpg', 1000, 100);

        Livewire::test(SavingsWidget::class)
            ->assertSeeInOrder(['Compression savings', 'Saved', '1.5 KB', '75% smaller, in 2 files', 'Size now', '500 B', '2 KB before compression', 'Originals kept', '2']);
    }

    public function test_the_widget_says_so_when_the_history_table_is_missing(): void
    {
        Schema::drop('compressor_files');
        $this->app->forgetInstance(History::class);

        Livewire::test(SavingsWidget::class)->assertSee('Not recorded')->assertSee('php artisan migrate');

        $this->assertFalse(CompressionHistory::canAccess());
    }

    public function test_the_page_lists_every_file_with_its_savings(): void
    {
        $this->compressed('photos/a.jpg', 1000, 400);
        Queue::fake();
        Storage::disk('uploads')->put('photos/waiting.jpg', 'bytes');
        Compressor::disk('uploads')->queue('photos/waiting.jpg');

        $this->assertTrue(CompressionHistory::canAccess());

        Livewire::test(CompressionHistory::class)
            ->assertCanSeeTableRecords(Compression::all())
            ->assertSee(['a.jpg', 'uploads: photos/a.jpg', 'Compressed', '1 KB', '400 B', '600 B (60%)', 'waiting.jpg', 'Compressing']);
    }

    public function test_the_page_restores_an_original_and_can_compress_it_again(): void
    {
        $this->compressed('a.jpg', 1000, 400);
        $record = Compression::firstOrFail();

        $page = Livewire::test(CompressionHistory::class)
            ->assertTableActionVisible('restore', $record)
            ->assertTableActionHidden('again', $record)
            ->callTableAction('restore', $record)
            ->assertNotified('1 file restored to its original');

        $this->assertSame(1000, Storage::disk('uploads')->size('a.jpg'));
        $this->assertSame(Compression::RESTORED, $record->refresh()->status);

        Queue::fake();

        $page->assertTableActionHidden('restore', $record)
            ->callTableAction('again', $record)
            ->assertNotified('1 file queued for compression');

        Queue::assertPushed(fn (CompressFile $job): bool => $job->disk === 'uploads' && $job->path === 'a.jpg');
        $this->assertSame(Compression::QUEUED, $record->refresh()->status);
    }

    public function test_the_page_restores_the_selected_files(): void
    {
        $this->compressed('a.jpg', 1000, 400);
        $this->compressed('b.jpg', 1000, 100);

        Livewire::test(CompressionHistory::class)
            ->callTableBulkAction('restoreSelected', Compression::all())
            ->assertNotified('2 files restored to their originals');

        $this->assertSame(0, Compression::query()->compressed()->count());
    }

    public function test_the_page_can_be_left_out_of_the_panel(): void
    {
        Filament::getCurrentOrDefaultPanel()->getPlugin('compressor')->historyPage(false);

        $this->assertFalse(CompressionHistory::canAccess());
    }

    public function test_the_column_says_what_each_record_saved(): void
    {
        $this->compressed('photos/1.jpg', 1000, 250);
        Storage::disk('uploads')->put('photos/2.jpg', 'bytes');
        Compressor::fake([new InternalServerException('The API is down.', 500)]);
        rescue(fn () => Compressor::disk('uploads')->compress('photos/2.jpg'), report: false);

        $first = Photo::create(['path' => 'photos/1.jpg']);
        $second = Photo::create(['path' => 'photos/2.jpg']);
        $third = Photo::create(['path' => 'photos/3.jpg']);

        PhotosTable::$column = fn () => SavingsColumn::make('path');

        Livewire::test(PhotosTable::class)
            ->assertTableColumnStateSet('path', '75% smaller', $first)
            ->assertTableColumnStateSet('path', 'Failed', $second)
            ->assertTableColumnStateSet('path', null, $third)
            ->assertSee('Not compressed')
            ->assertSee('Could not be compressed: The API is down.');
    }

    public function test_the_restore_action_shows_only_where_an_original_is_kept(): void
    {
        $this->compressed('photos/1.jpg', 1000, 250);

        $first = Photo::create(['path' => 'photos/1.jpg']);
        $second = Photo::create(['path' => 'photos/2.jpg']);

        PhotosTable::$recordAction = fn () => RestoreAction::make()->attribute('path');

        Livewire::test(PhotosTable::class)
            ->assertTableActionHidden('restoreOriginal', $second)
            ->callTableAction('restoreOriginal', $first)
            ->assertNotified('1 file restored to its original')
            ->assertTableActionHidden('restoreOriginal', $first);

        $this->assertSame(1000, Storage::disk('uploads')->size('photos/1.jpg'));
    }

    public function test_an_upload_field_says_what_was_saved_and_notifies(): void
    {
        Compressor::fake([['contents' => str_repeat('s', 400)]]);
        UploadForm::$field = fn () => FileUpload::make('photo')->helperText('Shown as before.')->compress(queue: false);

        Livewire::test(UploadForm::class)
            ->fillForm(['photo' => [UploadedFile::fake()->createWithContent('a.png', str_repeat('a', 1000))]])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified()
            ->assertSee('Compressed: 1 KB before, 400 B now. 600 B saved (60% smaller).')
            ->assertSee('Shown as before.');
    }

    public function test_an_upload_field_says_that_its_file_is_waiting(): void
    {
        Queue::fake();
        Compressor::fake();
        UploadForm::$field = fn () => FileUpload::make('photo')->compress();

        Livewire::test(UploadForm::class)
            ->assertDontSee('Waiting to be compressed')
            ->fillForm(['photo' => [UploadedFile::fake()->createWithContent('a.png', 'bytes')]])
            ->call('save')
            ->assertSee('Waiting to be compressed in the background.');
    }

    public function test_the_line_above_the_files_and_the_notification_can_be_turned_off(): void
    {
        Compressor::fake([['contents' => str_repeat('s', 400)]]);
        UploadForm::$field = fn () => FileUpload::make('photo')->compress(queue: false, feedback: false);

        Livewire::test(UploadForm::class)
            ->fillForm(['photo' => [UploadedFile::fake()->createWithContent('a.png', str_repeat('a', 1000))]])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotNotified()
            ->assertDontSee('Compressed:');

        $this->assertSame(1, Compression::query()->compressed()->count());
    }

    public function test_every_tenant_sees_and_restores_only_its_own_files(): void
    {
        [$first, $second] = $this->tenants();

        Filament::setTenant($first, isQuiet: true);
        $this->compressed('first.jpg', 1000, 400);

        Filament::setTenant($second, isQuiet: true);
        $this->compressed('second.jpg', 1000, 100);

        // Compressed on the command line: nobody's.
        Filament::setTenant(null, isQuiet: true);
        $this->compressed('nobody.jpg', 1000, 500);

        Filament::setTenant($first, isQuiet: true);

        Livewire::test(CompressionHistory::class)
            ->assertCanSeeTableRecords(Compression::where('path', 'first.jpg')->get())
            ->assertCanNotSeeTableRecords(Compression::where('path', '!=', 'first.jpg')->get());

        Livewire::test(SavingsWidget::class)->assertSee('600 B')->assertSee('60% smaller, in 1 file');

        // A record of this tenant that points at files of the other one, and at a file of nobody.
        $photo = Photo::create(['path' => 'second.jpg', 'gallery' => ['second.jpg', 'nobody.jpg']]);
        PhotosTable::$column = fn () => SavingsColumn::make('path');
        PhotosTable::$recordAction = fn () => RestoreAction::make()->attribute('gallery');

        Livewire::test(PhotosTable::class)
            ->assertTableColumnStateSet('path', null, $photo)
            ->callTableAction('restoreOriginal', $photo)
            ->assertNotified('1 file restored to its original');

        $this->assertSame(100, Storage::disk('uploads')->size('second.jpg'));
        $this->assertSame(1000, Storage::disk('uploads')->size('nobody.jpg'));
    }

    public function test_tenants_are_not_separated_when_the_plugin_is_told_so(): void
    {
        [$first, $second] = $this->tenants();

        Filament::setTenant($first, isQuiet: true);
        $this->compressed('first.jpg', 1000, 400);

        Filament::setTenant($second, isQuiet: true);
        Filament::getCurrentOrDefaultPanel()->getPlugin('compressor')->separateTenants(false);

        Livewire::test(CompressionHistory::class)->assertCanSeeTableRecords(Compression::all());

        Filament::getCurrentOrDefaultPanel()->getPlugin('compressor')->separateTenants();
    }

    /**
     * @return array{0: Photo, 1: Photo}
     */
    private function tenants(): array
    {
        // Any model can be a tenant; the photos stand in for teams here.
        return [Photo::create(['path' => 'team-1']), Photo::create(['path' => 'team-2'])];
    }

    private function compressed(string $path, int $before, int $after): void
    {
        Storage::disk('uploads')->put($path, str_repeat('a', $before));
        Compressor::fake([['contents' => str_repeat('s', $after)]]);
        Compressor::disk('uploads')->compress($path);
    }
}
