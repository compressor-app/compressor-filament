<?php

declare(strict_types=1);

namespace Compressor\Filament\Tests\Fixtures;

use Closure;
use Compressor\Filament\Actions\CompressBulkAction;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Component;

/**
 * A table of photos with one bulk action, which the test supplies.
 */
class PhotosTable extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    /** @var (Closure(): CompressBulkAction)|null */
    public static ?Closure $action = null;

    /** @var (Closure(): Action)|null */
    public static ?Closure $recordAction = null;

    /** @var (Closure(): Column)|null */
    public static ?Closure $column = null;

    public function table(Table $table): Table
    {
        return $table
            ->query(Photo::query())
            ->columns([TextColumn::make('path'), ...(self::$column ? [(self::$column)()] : [])])
            ->recordActions(self::$recordAction ? [(self::$recordAction)()] : [])
            ->toolbarActions(self::$action ? [(self::$action)()] : []);
    }

    public function render(): string
    {
        return '<div>{{ $this->table }}</div>';
    }
}
