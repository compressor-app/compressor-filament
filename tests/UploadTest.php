<?php

declare(strict_types=1);

namespace Compressor\Filament\Tests;

use Closure;
use Compressor\Exception\QuotaExceededException;
use Compressor\Filament\Tests\Fixtures\UploadForm;
use Compressor\Laravel\Facades\Compressor;
use Compressor\Laravel\Jobs\CompressFile;
use Filament\Forms\Components\FileUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;

class UploadTest extends TestCase
{
    private const WEBP = ['image' => ['output' => ['format' => 'webp']]];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('uploads');
        Storage::fake('s3');
    }

    public function test_a_field_without_compress_stores_the_file_and_sends_nothing(): void
    {
        Queue::fake();
        Compressor::fake();

        $path = $this->save(fn () => FileUpload::make('photo'), [$this->file('a.png', 'png bytes')])['photo'];

        $this->assertSame('png bytes', Storage::disk('uploads')->get($path));

        Compressor::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_compress_queues_a_job_for_the_stored_file_by_default(): void
    {
        Queue::fake();
        Compressor::fake();

        $options = ['image' => ['compression' => 'ultra']];

        $path = $this->save(fn () => FileUpload::make('photo')->compress($options), [$this->file('a.png', 'png bytes')])['photo'];

        $this->assertSame('png bytes', Storage::disk('uploads')->get($path));

        Queue::assertPushed(CompressFile::class, 1);
        Queue::assertPushed(fn (CompressFile $job): bool => $job->disk === 'uploads'
            && $job->path === $path
            && $job->options === $options
            && $job->to === null
            && $job->toDisk === null);

        Compressor::assertNothingSent();
    }

    public function test_the_queued_job_replaces_the_stored_file(): void
    {
        Compressor::fake([['contents' => 'small']]);

        $path = $this->save(fn () => FileUpload::make('photo')->compress(), [$this->file('a.png', 'the original bytes')])['photo'];

        $this->assertSame('small', Storage::disk('uploads')->get($path));

        Compressor::assertCompressed($path, 'uploads');
    }

    public function test_compress_stores_the_file_the_way_the_field_is_configured(): void
    {
        Queue::fake();
        Compressor::fake();

        $path = $this->save(
            fn () => FileUpload::make('photo')
                ->disk('s3')
                ->directory('avatars')
                ->visibility('public')
                ->preserveFilenames()
                ->compress(),
            [$this->file('me.png', 'png bytes')],
        )['photo'];

        $this->assertSame('avatars/me.png', $path);
        $this->assertSame('png bytes', Storage::disk('s3')->get($path));
        $this->assertSame('public', Storage::disk('s3')->getVisibility($path));

        Queue::assertPushed(fn (CompressFile $job): bool => $job->disk === 's3' && $job->path === 'avatars/me.png');
    }

    public function test_compress_keeps_a_custom_file_name_and_a_custom_way_of_storing(): void
    {
        Compressor::fake([['contents' => 'small'], ['contents' => 'small']]);

        $named = $this->save(
            fn () => FileUpload::make('photo')
                ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file): string => 'named-'.$file->getClientOriginalName())
                ->compress(queue: false),
            [$this->file('a.png', 'the original bytes')],
        )['photo'];

        $this->assertSame('named-a.png', $named);
        $this->assertSame('small', Storage::disk('uploads')->get('named-a.png'));

        $custom = $this->save(
            fn () => FileUpload::make('photo')
                ->saveUploadedFileUsing(function (TemporaryUploadedFile $file): string {
                    Storage::disk('uploads')->put('custom/b.png', $file->get());

                    return 'custom/b.png';
                })
                ->compress(queue: false),
            [$this->file('b.png', 'the original bytes')],
        )['photo'];

        $this->assertSame('custom/b.png', $custom);
        $this->assertSame('small', Storage::disk('uploads')->get('custom/b.png'));
    }

    public function test_without_the_queue_the_file_is_compressed_while_the_form_is_saved(): void
    {
        Queue::fake();
        Compressor::fake([['contents' => 'small']]);

        $path = $this->save(
            fn () => FileUpload::make('photo')->visibility('public')->compress(['image' => ['compression' => 'ultra']], queue: false),
            [$this->file('a.png', 'the original bytes')],
        )['photo'];

        $this->assertSame('small', Storage::disk('uploads')->get($path));
        $this->assertSame('public', Storage::disk('uploads')->getVisibility($path));

        Compressor::assertCompressed($path, 'uploads');
        Compressor::assertUploaded(fn (string $filename, array $options, string $contents): bool => $filename === basename($path)
            && $options === ['image' => ['compression' => 'ultra']]
            && $contents === 'the original bytes');

        Queue::assertNothingPushed();
    }

    public function test_a_result_that_is_not_smaller_leaves_the_upload_as_it_is(): void
    {
        Compressor::fake([['contents' => 'a result that is larger than the file']]);

        $path = $this->save(fn () => FileUpload::make('photo')->compress(queue: false), [$this->file('a.png', 'tiny')])['photo'];

        $this->assertSame('tiny', Storage::disk('uploads')->get($path));
    }

    public function test_a_converted_file_takes_the_place_of_the_upload(): void
    {
        Compressor::fake([['contents' => 'webp bytes']]);

        $path = $this->save(
            fn () => FileUpload::make('photo')->directory('photos')->preserveFilenames()->compress(self::WEBP, queue: false),
            [$this->file('cat.png', 'png bytes')],
        )['photo'];

        $this->assertSame('photos/cat.webp', $path);
        $this->assertSame('webp bytes', Storage::disk('uploads')->get('photos/cat.webp'));
        $this->assertSame(['photos/cat.webp'], Storage::disk('uploads')->allFiles());
    }

    public function test_the_original_name_is_stored_under_the_new_path(): void
    {
        Compressor::fake();

        $saved = $this->save(
            fn () => FileUpload::make('photo')->storeFileNamesIn('name')->compress(self::WEBP, queue: false),
            [$this->file('cat.png', 'png bytes')],
        );

        $this->assertStringEndsWith('.webp', $saved['photo']);
        $this->assertSame('cat.png', $saved['name']);
    }

    public function test_every_file_of_a_multiple_upload_is_compressed(): void
    {
        Compressor::fake([['contents' => 'one'], ['contents' => 'two']]);

        $paths = array_values($this->save(
            fn () => FileUpload::make('photo')->multiple()->preserveFilenames()->compress(self::WEBP, queue: false),
            [$this->file('a.png', 'the first file'), $this->file('b.jpg', 'the second file')],
        )['photo']);

        $this->assertSame(['a.webp', 'b.webp'], $paths);
        $this->assertSame('one', Storage::disk('uploads')->get('a.webp'));
        $this->assertSame('two', Storage::disk('uploads')->get('b.webp'));
        $this->assertSame(['a.webp', 'b.webp'], Storage::disk('uploads')->allFiles());
    }

    public function test_every_file_of_a_multiple_upload_is_queued(): void
    {
        Queue::fake();
        Compressor::fake();

        $paths = array_values($this->save(
            fn () => FileUpload::make('photo')->multiple()->compress(),
            [$this->file('a.png', 'the first file'), $this->file('b.jpg', 'the second file')],
        )['photo']);

        $this->assertCount(2, $paths);

        Queue::assertPushed(CompressFile::class, 2);

        foreach ($paths as $path) {
            Queue::assertPushed(fn (CompressFile $job): bool => $job->path === $path);
        }
    }

    public function test_a_failed_compression_keeps_the_upload_and_is_reported(): void
    {
        Exceptions::fake();
        Compressor::fake([new QuotaExceededException('Quota used up', 402, 'quota_exceeded')]);

        $path = $this->save(
            fn () => FileUpload::make('photo')->preserveFilenames()->compress(self::WEBP, queue: false),
            [$this->file('a.png', 'png bytes')],
        )['photo'];

        $this->assertSame('a.png', $path);
        $this->assertSame('png bytes', Storage::disk('uploads')->get('a.png'));

        Exceptions::assertReported(QuotaExceededException::class);
    }

    public function test_a_file_that_is_already_stored_is_not_compressed_again(): void
    {
        Queue::fake();
        Compressor::fake();
        Storage::disk('uploads')->put('old.png', 'png bytes');

        UploadForm::$field = fn () => FileUpload::make('photo')->compress();

        $saved = Livewire::test(UploadForm::class)
            ->fillForm(['photo' => ['old.png']])
            ->call('save')
            ->assertHasNoFormErrors()
            ->get('saved');

        $this->assertSame('old.png', $saved['photo']);

        Queue::assertNothingPushed();
    }

    public function test_a_queued_compression_cannot_convert_the_format(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"image.output.format" option cannot be used with compress() while it compresses in a queued job');

        FileUpload::make('photo')->compress(self::WEBP);
    }

    public function test_options_that_take_the_result_elsewhere_are_refused(): void
    {
        foreach (['async' => true, 'webhook' => true, 'store' => ['connector' => 'bucket']] as $key => $value) {
            try {
                FileUpload::make('photo')->compress([$key => $value], queue: false);
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('The "'.$key.'" option cannot be used with compress()', $e->getMessage());

                continue;
            }

            $this->fail('The "'.$key.'" option was accepted.');
        }
    }

    public function test_options_and_the_queue_can_depend_on_the_form(): void
    {
        Queue::fake();
        $fake = Compressor::fake([['contents' => 'small']]);

        $this->save(
            fn () => FileUpload::make('photo')->compress(
                fn (TemporaryUploadedFile $file): array => ['image' => ['compression' => str_ends_with($file->getClientOriginalName(), '.png') ? 'ultra' : 'medium']],
                queue: fn (): bool => false,
            ),
            [$this->file('me.png', 'the original bytes')],
        );

        Queue::assertNotPushed(CompressFile::class);
        $fake->assertUploaded(fn (string $name, array $options): bool => $options['image'] === ['compression' => 'ultra']);
    }

    public function test_options_from_a_closure_are_checked_when_the_form_is_saved(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('image.output.format');

        $this->save(
            fn () => FileUpload::make('photo')->compress(fn (): array => self::WEBP),
            [$this->file('me.png', 'the original bytes')],
        );
    }

    /**
     * Uploads the files to the field, saves the form and returns its state.
     *
     * @param  Closure(): FileUpload  $field
     * @param  array<int, UploadedFile>  $files
     * @return array<string, mixed>
     */
    private function save(Closure $field, array $files): array
    {
        UploadForm::$field = $field;

        return Livewire::test(UploadForm::class)
            ->fillForm(['photo' => $files])
            ->call('save')
            ->assertHasNoFormErrors()
            ->get('saved');
    }

    private function file(string $name, string $contents): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }
}
