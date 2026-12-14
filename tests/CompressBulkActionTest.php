<?php

declare(strict_types=1);

namespace Compressor\Filament\Tests;

use Compressor\Filament\Actions\CompressAction;
use Compressor\Filament\Actions\CompressBulkAction;
use Compressor\Filament\Tests\Fixtures\Photo;
use Compressor\Filament\Tests\Fixtures\PhotosTable;
use Compressor\Laravel\Facades\Compressor;
use Compressor\Laravel\Jobs\CompressFile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use LogicException;

class CompressBulkActionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        PhotosTable::$action = null;
        PhotosTable::$recordAction = null;

        Schema::create('photos', function (Blueprint $table): void {
            $table->id();
            $table->string('path')->nullable();
            $table->json('gallery')->nullable();
        });

        Photo::create(['path' => 'photos/1.jpg', 'gallery' => ['gallery/1a.jpg', 'gallery/1b.jpg']]);
        Photo::create(['path' => 'photos/2.jpg', 'gallery' => []]);
        Photo::create(['path' => null, 'gallery' => null]);
        Photo::create(['path' => 'photos/4.jpg', 'gallery' => ['gallery/4a.jpg']]);
    }

    public function test_it_queues_the_file_of_every_selected_record(): void
    {
        Queue::fake();
        Compressor::fake();

        $options = ['image' => ['compression' => 'ultra']];

        PhotosTable::$action = fn () => CompressBulkAction::make()->attribute('path')->disk('s3')->options($options);

        Livewire::test(PhotosTable::class)
            ->callTableBulkAction('compress', Photo::query()->whereKey([1, 2, 3])->get())
            ->assertNotified('2 files queued for compression');

        Queue::assertPushed(CompressFile::class, 2);

        foreach (['photos/1.jpg', 'photos/2.jpg'] as $path) {
            Queue::assertPushed(fn (CompressFile $job): bool => $job->disk === 's3' && $job->path === $path && $job->options === $options);
        }

        Compressor::assertNothingSent();
    }

    public function test_an_attribute_with_several_paths_queues_each_of_them(): void
    {
        Queue::fake();

        PhotosTable::$action = fn () => CompressBulkAction::make()->attribute('gallery');

        Livewire::test(PhotosTable::class)
            ->callTableBulkAction('compress', Photo::all())
            ->assertNotified('3 files queued for compression');

        Queue::assertPushed(CompressFile::class, 3);

        foreach (['gallery/1a.jpg', 'gallery/1b.jpg', 'gallery/4a.jpg'] as $path) {
            Queue::assertPushed(fn (CompressFile $job): bool => $job->disk === 'uploads' && $job->path === $path && $job->options === []);
        }
    }

    public function test_the_notification_counts_files_not_records(): void
    {
        Queue::fake();

        PhotosTable::$action = fn () => CompressBulkAction::make()->attribute('path');

        Livewire::test(PhotosTable::class)
            ->callTableBulkAction('compress', Photo::query()->whereKey([1])->get())
            ->assertNotified('1 file queued for compression');

        Livewire::test(PhotosTable::class)
            ->callTableBulkAction('compress', Photo::query()->whereKey([3])->get())
            ->assertNotified('No files to compress');

        Queue::assertPushed(CompressFile::class, 1);
    }

    public function test_the_queued_jobs_compress_the_files(): void
    {
        Storage::fake('uploads');
        Storage::disk('uploads')->put('photos/1.jpg', 'the original bytes');
        Compressor::fake([['contents' => 'small']]);

        PhotosTable::$action = fn () => CompressBulkAction::make()->attribute('path');

        Livewire::test(PhotosTable::class)->callTableBulkAction('compress', Photo::query()->whereKey([1])->get());

        $this->assertSame('small', Storage::disk('uploads')->get('photos/1.jpg'));
    }

    public function test_it_cannot_convert_the_format(): void
    {
        Queue::fake();

        PhotosTable::$action = fn () => CompressBulkAction::make()->attribute('path')->options(['image' => ['output' => ['format' => 'webp']]]);

        try {
            Livewire::test(PhotosTable::class)->callTableBulkAction('compress', Photo::all());
            $this->fail('No exception was thrown.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('"image.output.format" option cannot be used with CompressBulkAction', $e->getMessage());
        }

        Queue::assertNothingPushed();
    }

    public function test_it_needs_an_attribute(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('call attribute() with the attribute that holds the path');

        CompressBulkAction::make()->getAttribute();
    }

    public function test_the_action_of_a_record_queues_its_files(): void
    {
        Queue::fake();

        PhotosTable::$recordAction = fn () => CompressAction::make()->attribute('gallery')->disk('s3');

        Livewire::test(PhotosTable::class)
            ->callTableAction('compress', Photo::query()->findOrFail(1))
            ->assertNotified('2 files queued for compression');

        $this->assertSame(
            ['gallery/1a.jpg', 'gallery/1b.jpg'],
            Queue::pushed(CompressFile::class)->map(fn (CompressFile $job): string => $job->path)->all(),
        );
    }

    public function test_the_action_of_a_record_cannot_convert_the_format(): void
    {
        PhotosTable::$recordAction = fn () => CompressAction::make()->attribute('path')->options(['image' => ['output' => ['format' => 'webp']]]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('CompressAction');

        Livewire::test(PhotosTable::class)->callTableAction('compress', Photo::query()->findOrFail(1));
    }
}
