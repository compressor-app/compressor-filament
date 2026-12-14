<?php

declare(strict_types=1);

namespace Compressor\Filament\Forms;

use Closure;
use Compressor\Filament\CompressionOptions;
use Compressor\Filament\Savings;
use Compressor\Filament\Widgets\UsageWidget;
use Compressor\Laravel\CompressedFile;
use Compressor\Laravel\Compressor;
use Compressor\Laravel\History;
use Compressor\Laravel\MediaLibrary\Jobs\CompressMedia;
use Compressor\Laravel\MediaLibrary\MediaLibrary;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use LogicException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * What ->compress() adds to an upload field: the file is stored the way the
 * field stores it, then compressed where it is stored.
 *
 * @internal
 */
final class UploadCompression
{
    private const MEDIA_LIBRARY_UPLOAD = 'Filament\Forms\Components\SpatieMediaLibraryFileUpload';

    /**
     * @param  array<string, mixed>|Closure  $options  The settings of the API: image, video, audio, document.
     * @param  bool|Closure  $queue  Compress in a queued job instead of during the request.
     * @param  bool|Closure  $feedback  Say above the files of the field what compression did to them, and notify after a compression during the request.
     */
    public function __construct(
        private readonly array|Closure $options,
        private readonly bool|Closure $queue,
        private readonly bool|Closure $feedback = true,
    ) {
        // Options that are known now are checked now, where the field is defined.
        if (is_array($options) && is_bool($queue)) {
            $this->validate($options, $queue);
        }
    }

    /**
     * Wraps the callback the field stores an upload with.
     *
     * @param  Closure|null  $store  The callback set with saveUploadedFileUsing().
     */
    public function attachTo(BaseFileUpload $field, ?Closure $store): BaseFileUpload
    {
        if ($store === null) {
            throw new LogicException('compress() needs a field that stores its files: saveUploadedFileUsing() was set to null.');
        }

        $toMediaLibrary = is_a($field, self::MEDIA_LIBRARY_UPLOAD);

        if ($toMediaLibrary && is_array($this->options) && $this->options !== []) {
            throw new InvalidArgumentException(
                'compress() takes no options on SpatieMediaLibraryFileUpload: the files of the media library are '
                .'compressed with the options in "compressor.media_library.options".',
            );
        }

        // Between the label and the files: what compression did to them. The place
        // under the field is left to the helper text.
        $field->aboveContent(fn (BaseFileUpload $component): ?Text => $this->feedback($component, $toMediaLibrary));

        return $field->saveUploadedFileUsing(function (BaseFileUpload $component, TemporaryUploadedFile $file) use ($store, $toMediaLibrary): mixed {
            $stored = $component->evaluate($store, ['file' => $file]);

            if (! is_string($stored)) {
                return $stored;
            }

            $queue = (bool) $component->evaluate($this->queue, ['file' => $file]);

            if ($toMediaLibrary) {
                $this->compressMedia($stored, $queue);

                return $stored;
            }

            $options = (array) $component->evaluate($this->options, ['file' => $file]);

            $this->validate($options, $queue);

            return $this->compress($component->getDiskName(), $stored, $options, $queue, (bool) $component->evaluate($this->feedback));
        });
    }

    /**
     * Compresses a stored upload and returns the path the form should keep.
     *
     * @param  array<string, mixed>  $options
     */
    private function compress(string $disk, string $path, array $options, bool $queue, bool $feedback): string
    {
        $compressor = app(Compressor::class);

        if ($queue) {
            $compressor->disk($disk)->queue($path, $options);

            return $path;
        }

        try {
            $file = $compressor->disk($disk)->compress($path, $options);
        } catch (Throwable $exception) {
            // The upload is stored already: a failed compression must not lose it.
            report($exception);

            return $path;
        }

        if ($feedback) {
            $this->notify($file);
        }

        if ($file->path !== $path) {
            // The format changed and the result has a new name. The form keeps
            // the result, so the original is of no use any more.
            Storage::disk($disk)->delete($path);
        }

        return $file->path;
    }

    /**
     * Compresses the original of a media item the field has just added. Its
     * conversions are made from the uncompressed file first.
     *
     * Nothing is done when the media library support of the Laravel package
     * is turned on and covers the item: it is compressed already.
     */
    private function compressMedia(string $uuid, bool $queue): void
    {
        $mediaLibrary = app(MediaLibrary::class);

        /** @var Media|null $media */
        $media = $mediaLibrary->model()::query()->where('uuid', $uuid)->first();

        if ($media === null || ($mediaLibrary->enabled() && $mediaLibrary->compresses($media))) {
            return;
        }

        if ($queue) {
            app(History::class)->queued($media->disk, $media->getPathRelativeToRoot());

            CompressMedia::forMedia($media, waitUntil: time() + $mediaLibrary->waitForConversions());

            return;
        }

        try {
            CompressMedia::dispatchSync($media->getKey(), null, $media->getConnectionName());
        } catch (Throwable $exception) {
            // The media item is stored already: a failed compression must not lose it.
            report($exception);
        }
    }

    /**
     * The line above the files of the field: the savings of the files it holds, that
     * they are waiting, or why they could not be compressed. Null when
     * nothing is known about them.
     */
    private function feedback(BaseFileUpload $component, bool $toMediaLibrary): ?Text
    {
        if (! $component->evaluate($this->feedback)) {
            return null;
        }

        $stored = array_values(array_filter(
            Arr::wrap($component->getRawState()),
            fn (mixed $file): bool => is_string($file) && $file !== '',
        ));

        if ($stored === []) {
            return null;
        }

        $savings = $toMediaLibrary ? $this->mediaSavings($stored) : Savings::of($component->getDiskName(), $stored);
        $text = $savings->text();

        if ($text === null) {
            return null;
        }

        return Text::make($text)->color($savings->color());
    }

    /**
     * @param  array<int, string>  $uuids  The media items the field holds.
     */
    private function mediaSavings(array $uuids): Savings
    {
        $records = [];

        foreach (app(MediaLibrary::class)->model()::query()->whereIn('uuid', $uuids)->get()->groupBy('disk') as $disk => $items) {
            $paths = $items->map(fn (Media $media): string => $media->getPathRelativeToRoot())->all();

            array_push($records, ...array_values(app(History::class)->findMany((string) $disk, $paths)));
        }

        return Savings::from($records);
    }

    /**
     * Tells the user what a compression during the request saved.
     */
    private function notify(CompressedFile $file): void
    {
        if (! $file->written || $file->savedBytes() <= 0) {
            return;
        }

        $after = (int) ($file->job->output['size'] ?? 0);

        Notification::make()
            ->success()
            ->title(__('compressor-filament::savings.notification.title', ['name' => basename($file->path)]))
            ->body(__('compressor-filament::savings.notification.body', [
                'before' => UsageWidget::size($after + $file->savedBytes()),
                'after' => UsageWidget::size($after),
                'percent' => (int) round($file->savedPercent()),
            ]))
            ->send();
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function validate(array $options, bool $queue): void
    {
        CompressionOptions::validate(
            $options,
            $queue,
            'compress()',
            'Pass queue: false to compress while the form is saved; the new path is then stored in the form state.',
        );
    }
}
