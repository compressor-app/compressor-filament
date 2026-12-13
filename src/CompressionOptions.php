<?php

declare(strict_types=1);

namespace Compressor\Filament;

use InvalidArgumentException;

/**
 * Checks the settings of the API before they are used in a form or a table.
 *
 * @internal
 */
final class CompressionOptions
{
    /** Options that take the result away from the disk the file is on. */
    private const UNSUPPORTED = ['async', 'webhook', 'store'];

    /**
     * @param  array<string, mixed>  $options
     * @param  bool  $queued  Whether the file is compressed in a queued job.
     * @param  string  $subject  What the options were given to, for the message.
     * @param  string  $alternative  What to do instead of converting in a queued job.
     *
     * @throws InvalidArgumentException
     */
    public static function validate(array $options, bool $queued, string $subject, string $alternative): void
    {
        foreach (self::UNSUPPORTED as $key) {
            if (! empty($options[$key])) {
                throw new InvalidArgumentException(sprintf(
                    'The "%s" option cannot be used with %s: the result is written back to the disk the file is on.',
                    $key,
                    $subject,
                ));
            }
        }

        if (! $queued) {
            return;
        }

        foreach ($options as $type => $settings) {
            if (is_array($settings) && filled($settings['output']['format'] ?? null)) {
                throw new InvalidArgumentException(sprintf(
                    'The "%s.output.format" option cannot be used with %s while it compresses in a queued job: '
                    .'a converted file gets a new extension, so its path changes after the record was saved '
                    .'with the old one. %s',
                    $type,
                    $subject,
                    $alternative,
                ));
            }
        }
    }
}
