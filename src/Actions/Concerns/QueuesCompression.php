<?php

declare(strict_types=1);

namespace Compressor\Filament\Actions\Concerns;

use Closure;
use Compressor\Filament\CompressionOptions;
use Compressor\Laravel\Compressor;

/**
 * What the actions that compress the files of records share: where the
 * files are, and queueing a job for each of them.
 */
trait QueuesCompression
{
    use LocatesFiles;

    /** @var array<string, mixed>|Closure */
    protected array|Closure $compressionOptions = [];

    protected int $queuedFilesCount = 0;

    /**
     * The settings of the API: image, video, audio, document. The files are
     * compressed in queued jobs, so they cannot be converted to another format.
     *
     * @param  array<string, mixed>|Closure  $options
     */
    public function options(array|Closure $options): static
    {
        $this->compressionOptions = $options;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getOptions(): array
    {
        $options = $this->evaluate($this->compressionOptions);

        CompressionOptions::validate(
            $options,
            true,
            class_basename(static::class),
            'Convert files with Compressor::disk()->compress() instead, and save the new path to the record.',
        );

        return $options;
    }

    /**
     * Dispatches one job per file and returns how many were dispatched.
     *
     * @param  iterable<array-key, mixed>  $records
     */
    protected function queue(iterable $records): int
    {
        $options = $this->getOptions();
        $disk = app(Compressor::class)->disk($this->getDiskName());

        $count = 0;

        foreach ($records as $record) {
            foreach ($this->paths($record) as $path) {
                $disk->queue($path, $options);
                $count++;
            }
        }

        return $count;
    }
}
