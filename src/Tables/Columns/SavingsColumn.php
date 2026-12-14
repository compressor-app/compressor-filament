<?php

declare(strict_types=1);

namespace Compressor\Filament\Tables\Columns;

use Closure;
use Compressor\Filament\Savings;
use Compressor\Laravel\History;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Says what compression saved on the files of a record, as a badge:
 * SavingsColumn::make('photo')->disk('s3'). The name of the column is the
 * attribute that holds the path, or an array of paths.
 *
 * For a collection of spatie/laravel-medialibrary:
 * SavingsColumn::make('gallery')->mediaCollection('gallery').
 */
class SavingsColumn extends TextColumn
{
    protected string|Closure|null $diskName = null;

    protected string|Closure|null $mediaCollection = null;

    /** @var array<string, Savings> */
    protected array $savings = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('compressor-filament::savings.column'));

        $this->badge();

        $this->placeholder(__('compressor-filament::savings.short.none'));

        $this->getStateUsing(fn (Model $record): ?string => $this->savingsOf($record)->short());

        $this->color(fn (Model $record): string => $this->savingsOf($record)->color());

        $this->icon(fn (Model $record) => $this->savingsOf($record)->icon());

        $this->tooltip(fn (Model $record): ?string => $this->savingsOf($record)->text());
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
     * Read the files from a collection of the media library instead of an attribute.
     */
    public function mediaCollection(string|Closure|null $collection): static
    {
        $this->mediaCollection = $collection;

        return $this;
    }

    public function getDiskName(): string
    {
        return $this->evaluate($this->diskName) ?? config('filament.default_filesystem_disk');
    }

    public function savingsOf(Model $record): Savings
    {
        return $this->savings[$record::class.':'.$record->getKey()] ??= $this->read($record);
    }

    protected function read(Model $record): Savings
    {
        $collection = $this->evaluate($this->mediaCollection);

        if (blank($collection)) {
            return Savings::of($this->getDiskName(), array_values(array_filter(
                Arr::wrap(data_get($record, $this->getName())),
                fn (mixed $path): bool => is_string($path) && $path !== '',
            )));
        }

        $records = [];

        // @phpstan-ignore method.notFound (a model of the media library)
        foreach ($record->getMedia($collection)->groupBy('disk') as $disk => $items) {
            $paths = $items->map(fn ($media): string => $media->getPathRelativeToRoot())->all();

            array_push($records, ...array_values(app(History::class)->findMany((string) $disk, $paths)));
        }

        return Savings::from($records);
    }
}
