<?php

declare(strict_types=1);

namespace Compressor\Filament\Actions\Concerns;

use Closure;
use Illuminate\Support\Arr;
use LogicException;

/**
 * Where the files of a record are: the attribute that holds their paths,
 * and the disk they are on.
 */
trait LocatesFiles
{
    protected string|Closure|null $attribute = null;

    protected string|Closure|null $diskName = null;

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
     * The paths of the files of a record.
     *
     * @return array<int, string>
     */
    protected function paths(mixed $record): array
    {
        return array_values(array_filter(
            Arr::wrap(data_get($record, $this->getAttribute())),
            fn (mixed $path): bool => is_string($path) && $path !== '',
        ));
    }
}
