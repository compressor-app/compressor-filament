<?php

declare(strict_types=1);

namespace Compressor\Filament\Tests;

use Closure;
use Compressor\Filament\Tests\Fixtures\MediaForm;
use Compressor\Laravel\Facades\Compressor;
use Compressor\Laravel\MediaLibrary\Jobs\CompressMedia;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;

class MediaLibraryUploadTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), MediaLibraryServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('media-library.disk_name', 'media');
        $app['config']->set('filament.default_filesystem_disk', 'media');
        $app['config']->set('filesystems.disks.media', ['driver' => 'local', 'root' => storage_path('framework/testing/disks/media')]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');

        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
        });

        (require __DIR__.'/../vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub')->up();
    }

    public function test_compress_queues_the_original_of_the_media_item(): void
    {
        Queue::fake([CompressMedia::class]);

        $media = $this->save(fn () => SpatieMediaLibraryFileUpload::make('photo')->collection('photos')->compress());

        Queue::assertPushed(fn (CompressMedia $job): bool => $job->mediaId === $media->getKey() && $job->conversion === null);
    }

    public function test_the_queued_job_replaces_the_file_of_the_media_item(): void
    {
        Compressor::fake([['contents' => 'small']]);

        $media = $this->save(fn () => SpatieMediaLibraryFileUpload::make('photo')->compress());

        $this->assertSame('small', Storage::disk('media')->get($media->getPathRelativeToRoot()));
        $this->assertSame(5, $media->refresh()->size);
    }

    public function test_without_the_queue_the_media_item_is_compressed_while_the_form_is_saved(): void
    {
        // A queue that drops its jobs: only what runs during the request compresses.
        config(['queue.default' => 'null']);

        Compressor::fake([['contents' => 'small']]);

        $media = $this->save(fn () => SpatieMediaLibraryFileUpload::make('photo')->compress(queue: false));

        $this->assertSame('small', Storage::disk('media')->get($media->getPathRelativeToRoot()));
    }

    public function test_nothing_is_added_when_the_media_library_support_compresses_the_item_already(): void
    {
        config(['compressor.media_library.enabled' => true]);

        Queue::fake([CompressMedia::class]);

        $this->save(fn () => SpatieMediaLibraryFileUpload::make('photo')->compress());

        // One job, from the media library support of the Laravel package.
        Queue::assertPushed(CompressMedia::class, 1);
    }

    public function test_a_field_without_compress_sends_nothing(): void
    {
        Queue::fake([CompressMedia::class]);
        $fake = Compressor::fake();

        $this->save(fn () => SpatieMediaLibraryFileUpload::make('photo'));

        Queue::assertNotPushed(CompressMedia::class);
        $fake->assertNothingSent();
    }

    public function test_options_belong_in_the_configuration_of_the_media_library_support(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('compressor.media_library.options');

        SpatieMediaLibraryFileUpload::make('photo')->compress(['image' => ['compression' => 'ultra']]);
    }

    /**
     * Uploads a file to the field, saves the form and returns the media item.
     *
     * @param  Closure(): SpatieMediaLibraryFileUpload  $field
     */
    private function save(Closure $field): Media
    {
        MediaForm::$field = $field;

        Livewire::test(MediaForm::class)
            ->fillForm(['photo' => [UploadedFile::fake()->createWithContent('me.jpg', 'the original bytes of the photo')]])
            ->call('save')
            ->assertHasNoFormErrors();

        return Media::query()->firstOrFail();
    }
}
