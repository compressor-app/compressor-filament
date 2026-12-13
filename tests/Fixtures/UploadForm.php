<?php

declare(strict_types=1);

namespace Compressor\Filament\Tests\Fixtures;

use Closure;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;

/**
 * A form with one upload field, which the test supplies.
 */
class UploadForm extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    /** @var (Closure(): BaseFileUpload)|null */
    public static ?Closure $field = null;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<string, mixed> */
    public array $saved = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([(self::$field)()])->statePath('data');
    }

    public function save(): void
    {
        $this->saved = $this->form->getState();
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}
