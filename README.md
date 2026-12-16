<div class="filament-hidden">

# Compressor for Filament

[![Packagist](https://img.shields.io/packagist/v/compressor-app/compressor-filament.svg)](https://packagist.org/packages/compressor-app/compressor-filament) [![CI](https://github.com/compressor-app/compressor-filament/actions/workflows/ci.yml/badge.svg)](https://github.com/compressor-app/compressor-filament/actions/workflows/ci.yml) [![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

![Compressor for Filament](https://raw.githubusercontent.com/compressor-app/compressor-filament/main/art/banner.jpg)

</div>

> **Try Compressor free.** Every account starts with 200 MB of compression and full API access. No credit card needed. [Create a free account](https://app.compressor.app/signup?utm_source=github&utm_medium=readme&utm_campaign=compressor-filament)

[![Watch the 32-second video: Compressor for Filament](https://compressor.app/assets/images/videos/filament-play.jpg)](https://compressor.app/videos/filament)

The official [Filament](https://filamentphp.com) plugin for the [Compressor API](https://compressor.app/docs/api/getting-started).
Add `->compress()` to an upload field and its files are compressed where they are stored: images, video, audio and PDF documents. The panel then shows what that saved, on the field, in your tables and on a history page, and every file can be restored to its original with one click.

We are the team behind Compressor. File compression and optimization is our entire business, and we build and maintain this plugin ourselves.

[Laravel package](https://github.com/compressor-app/compressor-laravel) · [Overview and recipes](https://compressor.app/integrations/filament) · [API reference](https://compressor.app/docs/api/getting-started) · [API keys](https://app.compressor.app) · [Help](https://compressor.app/help)

```php
use Filament\Forms\Components\FileUpload;

FileUpload::make('photo')
    ->disk('s3')
    ->directory('photos')
    ->compress();
```

It is built on the [Laravel package](https://github.com/compressor-app/compressor-laravel), which is installed with it. Every setting of the API can be passed as it is written in the API documentation.

- **One call.** `->compress()` on `FileUpload`, on every field that extends `BaseFileUpload`, and on `SpatieMediaLibraryFileUpload`.
- **In the background.** Files are compressed in a queued job, so saving the form does not wait. Or while the form is saved, if you prefer.
- **Feedback on the field.** A line above the files says what compression saved, that a file is in the queue, or why it failed.
- **Savings in tables.** `SavingsColumn` shows the saving of a file as a badge.
- **History and restore.** A page lists every compressed file with its size before and after. Originals are kept, so a file can be restored with one click.
- **Actions and widgets.** Compress or restore the files of one record or of a selection. The dashboard shows the savings and the quota of your account.
- **Tenancy.** In a panel with tenancy, every tenant sees and restores its own files only.
- **No binaries.** Nothing to install on the server. The work is done by the API.

![Savings as badges in a table](https://raw.githubusercontent.com/compressor-app/compressor-filament/main/art/table.jpg)

## Requirements

- PHP 8.2 or later
- Laravel 12 or 13
- Filament 4 or 5

## Installation

```sh
composer require compressor-app/compressor-filament
```

Add your API key to `.env`. The key is on the API Keys page of the [dashboard](https://app.compressor.app):

```ini
COMPRESSOR_API_KEY=your-api-key
```

Check the setup:

```sh
php artisan compressor:check
```

`->compress()` on upload fields and the actions work right away. For the "Compressor" page and the dashboard widgets, add the plugin to your panel:

```php
use Compressor\Filament\CompressorPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(CompressorPlugin::make());
}
```

## Upload fields

`->compress()` is available on `FileUpload` and on every field that extends `BaseFileUpload`. The file is stored the way the field stores it, with its disk, directory, visibility and file name, and is then compressed where it is stored.

### In the background

By default the file is compressed in a queued job, so saving the form does not wait for it:

```php
FileUpload::make('video')
    ->disk('s3')
    ->compress(['video' => ['compression' => 'high']]);
```

The job is `Compressor\Laravel\Jobs\CompressFile` of the Laravel package. Its connection and queue come from `compressor.queue` (`COMPRESSOR_QUEUE_CONNECTION`, `COMPRESSOR_QUEUE`), and the `FileCompressed` and `FileCompressionFailed` events of the Laravel package tell you how it went.

A queued compression cannot convert a file to another format: the converted file would get a new extension after the record was saved with the old path. Options with `output.format` are refused in this mode.

### Options that depend on the form

Both arguments take a closure, which gets what Filament injects into the closures of a field (`$get`, `$record`, `$state`) and the uploaded `$file`:

```php
FileUpload::make('photo')
    ->compress(
        fn (Get $get): array => ['image' => ['compression' => $get('is_print') ? 'medium' : 'ultra']],
        queue: fn (Get $get): bool => ! $get('publish_now'),
    );
```

### While the form is saved

With `queue: false` the file is compressed during the request, and the path of the result is what the form stores. This is the mode that can convert:

```php
FileUpload::make('photo')
    ->image()
    ->compress(['image' => ['output' => ['format' => 'webp']]], queue: false);
```

`photos/me.png` is stored as `photos/me.webp`, and the PNG is deleted. Saving the form waits for the API, which is fine for images and too slow for long videos.

Things to know:

- A result that is not smaller is not written. The upload stays as it is.
- When the compression fails, the upload is kept, the exception is reported with `report()`, and the form is saved with the original file.
- A file that is already stored is not compressed again when the record is edited.
- With `->multiple()`, every file is compressed.

### Media library uploads

`->compress()` also works on `SpatieMediaLibraryFileUpload`, the field of `filament/spatie-laravel-media-library-plugin`. The original of the media item is compressed after the media library stored it, and after its conversions were made from it:

```php
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;

SpatieMediaLibraryFileUpload::make('photos')
    ->collection('photos')
    ->multiple()
    ->compress();
```

The field takes no options here: media library files are compressed with `compressor.media_library.options` of the Laravel package, and keep their format.

To compress the conversions as well, and every file added outside Filament, turn on the [media library support](https://github.com/compressor-app/compressor-laravel#media-library) of the Laravel package. The field then leaves the work to it:

```ini
COMPRESSOR_MEDIA_LIBRARY=true
```

### Static analysis

`compress()` is added to the fields at runtime, so PHPStan and Larastan do not know it. The package ships an extension that declares it. With `phpstan/extension-installer` it is loaded on its own; otherwise include it:

```neon
includes:
    - vendor/compressor-app/compressor-filament/extension.neon
```

## Actions

`CompressBulkAction` queues compression for the files of the selected records of a table, and `CompressAction` for the files of one record:

```php
use Compressor\Filament\Actions\CompressAction;
use Compressor\Filament\Actions\CompressBulkAction;

public function table(Table $table): Table
{
    return $table
        ->columns([/* ... */])
        ->recordActions([
            CompressAction::make()->attribute('photo')->disk('s3'),
        ])
        ->toolbarActions([
            CompressBulkAction::make()
                ->attribute('photo')
                ->disk('s3')
                ->options(['image' => ['compression' => 'high']]),
        ]);
}
```

- `attribute()` names the attribute that holds the path, or an array of paths.
- `disk()` defaults to the disk Filament stores uploads on.
- One job is queued per file, and the notification says how many were queued.
- Like the queued upload, they cannot convert to another format.

Both are Filament actions, so `->visible()`, `->authorize()` and the other methods of actions apply.

## Savings, history and restore

The plugin shows what compression did, in four places. They read the history the Laravel package keeps, so create its table once:

```bash
php artisan migrate
```

**On the upload field.** A field with `->compress()` says what happened to the files it holds: "Compressed: 625.6 KB before, 211.7 KB now. 413.9 KB saved (66% smaller).", that a file is waiting in the queue, or why it could not be compressed. A file compressed while the form is saved also sends a notification with the saving. To leave both out on a field, pass `feedback: false`:

```php
FileUpload::make('photo')->compress(feedback: false);
```

![The line above an upload field says what compression saved](https://raw.githubusercontent.com/compressor-app/compressor-filament/main/art/field.jpg)

**In a table.** `SavingsColumn` is a badge with the saving of the files of each record. Its name is the attribute that holds the path, or an array of paths:

```php
use Compressor\Filament\Tables\Columns\SavingsColumn;

SavingsColumn::make('photo')->disk('s3'),

// A collection of the media library:
SavingsColumn::make('gallery')->mediaCollection('gallery'),
```

**On the "Compressor" page.** The plugin adds a page to the navigation that lists every compressed file: size before and now, the saving, the status (compressing, compressed, failed with the reason), and when. It refreshes by itself, so a file that is waiting turns into a saving without a reload. Each row can be restored to its original or compressed again, and so can a selection.

![The Compressor page lists every compressed file](https://raw.githubusercontent.com/compressor-app/compressor-filament/main/art/history.jpg)

**On the dashboard.** `SavingsWidget` shows the total saved, the size now against the size before, and how many originals are kept.

### Restore

Before compression replaces a file, the Laravel package keeps the original (see [its documentation](https://github.com/compressor-app/compressor-laravel#savings-originals-and-restore) for where, and how to turn that off). `RestoreAction` puts it back for the files of one record, and only shows on records that have an original:

```php
use Compressor\Filament\Actions\RestoreAction;

RestoreAction::make()->attribute('photo')->disk('s3'),
```

### Panels with tenancy

In a panel with [tenancy](https://filamentphp.com/docs/panels/tenancy), a file belongs to the tenant it was queued or compressed from. Every tenant then sees its own files only: on the "Compressor" page, in the savings on the dashboard, in `SavingsColumn`, and `RestoreAction` does not restore a file of another tenant. Nothing has to be set up.

Files compressed outside a panel, on the command line or in your own code, belong to no tenant and are in no tenant's list. To give them an owner, see `resolveOwnerUsing()` in the documentation of the Laravel package. For one list of all files, for example in a panel of your own staff:

```php
CompressorPlugin::make()->separateTenants(false);
```

### Leaving parts out

```php
CompressorPlugin::make()
    ->historyPage(false)     // no "Compressor" page
    ->savingsWidget(false)   // no savings on the dashboard
    ->usageWidget(false)     // no quota on the dashboard
    ->navigationGroup('Settings')
    ->navigationSort(90);
```

`authorize()` decides who sees the page and both widgets.

## Usage widget

The plugin adds a widget to the dashboard of the panel with the quota of the account behind the API key: used, remaining, and whether the quota is given once or every month.

```php
CompressorPlugin::make()
    ->authorize(fn () => auth()->user()->isAdmin());   // who sees the widget

CompressorPlugin::make()
    ->usageWidget(false);                               // no widget
```

The answer of the API is cached for 60 seconds. Without an API key, or when the API cannot be reached, the widget says so and the dashboard loads as usual.

To place the widget yourself, turn it off in the plugin and add `Compressor\Filament\Widgets\UsageWidget` to a page.

## Translations

The texts of the action and the widget can be changed or translated:

```sh
php artisan vendor:publish --tag=compressor-filament-translations
```

## Testing

`Compressor::fake()` of the Laravel package stands in for the API, so nothing leaves the application:

```php
use Compressor\Laravel\Facades\Compressor;
use Compressor\Laravel\Jobs\CompressFile;
use Illuminate\Support\Facades\Queue;

public function test_an_uploaded_photo_is_queued_for_compression(): void
{
    Queue::fake();
    Compressor::fake();

    // Fill and save your form with Livewire::test(...)

    Queue::assertPushed(CompressFile::class, fn (CompressFile $job) => $job->disk === 's3');
}
```

## Support

Write to [support@compressor.app](mailto:support@compressor.app), see [compressor.app/help](https://compressor.app/help), or open an [issue](https://github.com/compressor-app/compressor-filament/issues) in this repository.

To report a security problem, see [SECURITY.md](https://github.com/compressor-app/compressor-filament/blob/main/SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).
