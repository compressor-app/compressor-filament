<?php

declare(strict_types=1);

namespace Compressor\Filament\Actions\Concerns;

use Closure;
use Compressor\Filament\CompressionOptions;
use Compressor\Laravel\Compressor;
use Illuminate\Support\Arr;
use LogicException;

/**
 * What the actions that compress the files of records share: where the
 * files are, and queueing a job for each of them.
 */
trait QueuesCompression
{
    protected string|Closure|null $attribute = null;

    protected string|Closure|null $diskName = null;

    /** @var array<string, mixed>|Closure */
    protected array|Closure $compressionOptions = [];

    protected int $queuedFilesCount = 0;

    /**
     * The attribute of the record that holds the path of the file, or an
     * array of paths. Dot notation reaches into arrays and relations.
     */
    public function attribute(string|Closure|null $attribute): static
    {
        $this->attribute = $attribute;

        return $this;
    }

    /**
     * The disk the files are on. Defaults to the disk Filament stores
     * uploads on: filament.default_filesystem_disk.
     */
    public function disk(string|Closure|null $name): static
    {
        $this->diskName = $name;

        return $this;
    }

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

    public function getAttribute(): string
    {
        $attribute = $this->evaluate($this->attribute);

        if (blank($attribute)) {
            throw new LogicException(sprintf(
                'The action [%s] does not know where the files are: call attribute() with the attribute that holds the path.',
                $this->getName(),
            ));
        }

        return $attribute;
    }

    public function getDiskName(): string
    {
        return $this->evaluate($this->diskName) ?? config('filament.default_filesystem_disk');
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
        $attribute = $this->getAttribute();
        $options = $this->getOptions();
        $disk = app(Compressor::class)->disk($this->getDiskName());

        $count = 0;

        foreach ($records as $record) {
            foreach (Arr::wrap(data_get($record, $attribute)) as $path) {
                if (is_string($path) && $path !== '') {
                    $disk->queue($path, $options);
                    $count++;
                }
            }
        }

        return $count;
    }
}
