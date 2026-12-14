<?php

declare(strict_types=1);

namespace Compressor\Filament;

use Compressor\Laravel\Models\Compression;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

/**
 * In a panel with tenancy, every tenant sees and restores its own files only.
 *
 * A file gets its tenant when it is queued or compressed from the panel.
 * Files without one, compressed on the command line or before the panel had
 * tenants, are in no list of a tenant; where a record of the tenant points
 * to such a file, its savings are still shown.
 *
 * @internal
 */
final class Tenancy
{
    /**
     * The tenant the files are limited to: null in a panel without tenancy,
     * and when the plugin is told not to separate tenants.
     */
    public static function current(): ?Model
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        if ($panel !== null && $panel->hasPlugin(CompressorPlugin::ID)) {
            $plugin = $panel->getPlugin(CompressorPlugin::ID);

            if ($plugin instanceof CompressorPlugin && ! $plugin->separatesTenants()) {
                return null;
            }
        }

        $tenant = rescue(fn () => Filament::getTenant(), null, false);

        return $tenant instanceof Model ? $tenant : null;
    }

    /**
     * Whether the current user may see and restore the file. A file of
     * another tenant is never allowed.
     */
    public static function allows(Compression $record): bool
    {
        $tenant = self::current();

        return $tenant === null || ! $record->hasOwner() || $record->isOwnedBy($tenant);
    }
}
