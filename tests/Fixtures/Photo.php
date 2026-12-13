<?php

declare(strict_types=1);

namespace Compressor\Filament\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string|null $path
 * @property array<int, string>|null $gallery
 */
class Photo extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['gallery' => 'array'];
    }
}
