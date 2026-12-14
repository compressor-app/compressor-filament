<?php

declare(strict_types=1);

namespace Compressor\Filament\Tests\Fixtures;

use Closure;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;

/**
 * A form of a post with one media library upload field, which the test supplies.
 */
class MediaForm extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    /** @var (Closure(): SpatieMediaLibraryFileUpload)|null */
    public static ?Closure $field = null;

    public Post $post;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->post = Post::create();

        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([(self::$field)()])->statePath('data')->model($this->post);
    }

    public function save(): void
    {
        $this->form->getState();
        $this->form->saveRelationships();
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}
