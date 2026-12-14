<?php

declare(strict_types=1);

namespace Compressor\Filament;

use Compressor\Filament\Widgets\UsageWidget;
use Compressor\Laravel\History;
use Compressor\Laravel\Models\Compression;
use Filament\Support\Icons\Heroicon;

/**
 * What compression did to the files of one field or one record, in the
 * words and colours the panel shows.
 */
final class Savings
{
    /**
     * @param  array<string, int>  $statuses  How many files have each status.
     */
    private function __construct(
        public readonly array $statuses,
        public readonly int $before,
        public readonly int $after,
        public readonly int $originals,
        public readonly ?string $error,
    ) {}

    /**
     * @param  array<int, string>  $paths
     */
    public static function of(string $disk, array $paths): self
    {
        return self::from(array_values(app(History::class)->findMany($disk, array_values(array_unique($paths)))));
    }

    /**
     * @param  array<int, Compression>  $records
     */
    public static function from(array $records): self
    {
        $statuses = [];
        $before = $after = $originals = 0;
        $error = null;

        foreach ($records as $record) {
            // A path that leads to the file of another tenant says nothing about it.
            if (! Tenancy::allows($record)) {
                continue;
            }

            $statuses[$record->status] = ($statuses[$record->status] ?? 0) + 1;

            if ($record->isCompressed()) {
                $before += (int) $record->original_size;
                $after += (int) $record->size;
                $originals += $record->hasOriginal() ? 1 : 0;
            }

            if ($record->status === Compression::FAILED) {
                $error ??= $record->error;
            }
        }

        return new self($statuses, $before, $after, $originals, $error);
    }

    public function count(string $status): int
    {
        return $this->statuses[$status] ?? 0;
    }

    /**
     * Whether nothing is known about the files.
     */
    public function isEmpty(): bool
    {
        return $this->statuses === [];
    }

    public function saved(): int
    {
        return max(0, $this->before - $this->after);
    }

    public function percent(): int
    {
        return $this->before > 0 ? (int) round($this->saved() / $this->before * 100) : 0;
    }

    /**
     * The status that says most about the files: a failure before a wait, a
     * wait before a saving.
     */
    public function status(): ?string
    {
        foreach ([Compression::FAILED, Compression::QUEUED, Compression::COMPRESSED, Compression::UNCHANGED, Compression::RESTORED] as $status) {
            if ($this->count($status) > 0) {
                return $status;
            }
        }

        return null;
    }

    /**
     * A few words, for a badge: "66% smaller".
     */
    public function short(): ?string
    {
        return match ($this->status()) {
            Compression::COMPRESSED => __('compressor-filament::savings.short.compressed', ['percent' => $this->percent()]),
            Compression::QUEUED => __('compressor-filament::savings.short.queued'),
            Compression::FAILED => __('compressor-filament::savings.short.failed'),
            Compression::UNCHANGED => __('compressor-filament::savings.short.unchanged'),
            Compression::RESTORED => __('compressor-filament::savings.short.restored'),
            default => null,
        };
    }

    /**
     * A full sentence: "625.6 KB before, 211.7 KB now: 66% smaller."
     */
    public function text(): ?string
    {
        $status = $this->status();

        return match ($status) {
            Compression::COMPRESSED => trans_choice('compressor-filament::savings.text.compressed', $this->count($status), [
                'count' => $this->count($status),
                'before' => UsageWidget::size($this->before),
                'after' => UsageWidget::size($this->after),
                'saved' => UsageWidget::size($this->saved()),
                'percent' => $this->percent(),
            ]),
            Compression::QUEUED => trans_choice('compressor-filament::savings.text.queued', $this->count($status), ['count' => $this->count($status)]),
            Compression::FAILED => __('compressor-filament::savings.text.failed', ['error' => $this->error ?? __('compressor-filament::savings.text.unknown_error')]),
            Compression::UNCHANGED => __('compressor-filament::savings.text.unchanged'),
            Compression::RESTORED => __('compressor-filament::savings.text.restored'),
            default => null,
        };
    }

    public function color(): string
    {
        return self::statusColor($this->status());
    }

    public function icon(): ?Heroicon
    {
        return match ($this->status()) {
            Compression::COMPRESSED => Heroicon::OutlinedCheckCircle,
            Compression::QUEUED => Heroicon::OutlinedClock,
            Compression::FAILED => Heroicon::OutlinedExclamationTriangle,
            Compression::RESTORED => Heroicon::OutlinedArrowUturnLeft,
            default => null,
        };
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            Compression::COMPRESSED => 'success',
            Compression::QUEUED => 'warning',
            Compression::FAILED => 'danger',
            default => 'gray',
        };
    }
}
