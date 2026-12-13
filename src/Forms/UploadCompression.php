<?php

declare(strict_types=1);

namespace Compressor\Filament\Forms;

use Closure;
use Compressor\Filament\CompressionOptions;
use Compressor\Laravel\Compressor;
use Filament\Forms\Components\BaseFileUpload;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use LogicException;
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
     * @param  array<string, mixed>  $options  The settings of the API: image, video, audio, document.
     * @param  bool  $queue  Compress in a queued job instead of during the request.
     */
    public function __construct(
        private readonly array $options,
        private readonly bool $queue,
    ) {
        CompressionOptions::validate(
            $options,
            $queue,
            'compress()',
            'Pass queue: false to compress while the form is saved; the new path is then stored in the form state.',
        );
    }

    /**
     * Wraps the callback the field stores an upload with.
     *
     * @param  Closure|null  $store  The callback set with saveUploadedFileUsing().
     */
    public function attachTo(BaseFileUpload $field, ?Closure $store): BaseFileUpload
    {
        if (is_a($field, self::MEDIA_LIBRARY_UPLOAD)) {
            throw new LogicException(
                'compress() cannot be used on SpatieMediaLibraryFileUpload: its files are stored by the media library, '
                .'not by the field. Compress media library files with the media library support of compressor-app/compressor-laravel.',
            );
        }

        if ($store === null) {
            throw new LogicException('compress() needs a field that stores its files: saveUploadedFileUsing() was set to null.');
        }

        return $field->saveUploadedFileUsing(function (BaseFileUpload $component, TemporaryUploadedFile $file) use ($store): mixed {
            $path = $component->evaluate($store, ['file' => $file]);

            return is_string($path) ? $this->compress($component->getDiskName(), $path) : $path;
        });
    }

    /**
     * Compresses a stored upload and returns the path the form should keep.
     */
    private function compress(string $disk, string $path): string
    {
        $compressor = app(Compressor::class);

        if ($this->queue) {
            $compressor->disk($disk)->queue($path, $this->options);

            return $path;
        }

        try {
            $file = $compressor->disk($disk)->compress($path, $this->options);
        } catch (Throwable $exception) {
            // The upload is stored already: a failed compression must not lose it.
            report($exception);

            return $path;
        }

        if ($file->path !== $path) {
            // The format changed and the result has a new name. The form keeps
            // the result, so the original is of no use any more.
            Storage::disk($disk)->delete($path);
        }

        return $file->path;
    }
}
