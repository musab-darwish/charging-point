<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;

/**
 * What the backup folder really holds, for the owner's notice on the day page:
 * the days without a copy, and whether the newest copy is up to date. Every
 * copy is the whole database, so a missed day is covered by the next one.
 */
final class BackupStatus
{
    /** A missed day is mentioned for this long. */
    public const DAYS = 7;

    /** Whether the folder can be read (Google Drive may not be running). */
    public readonly bool $reachable;

    /** The day of the newest copy. */
    public readonly ?CarbonImmutable $last;

    /** @var Collection<int, CarbonImmutable> The recent days without a copy, oldest first. */
    public readonly Collection $missed;

    private function __construct(string $folder)
    {
        $this->reachable = File::isDirectory($folder);

        $days = collect($this->reachable ? File::glob($folder.DIRECTORY_SEPARATOR.'nuqta-shahn-*.sql.gz') : [])
            ->map(fn (string $file) => preg_match('/(\d{4}-\d{2}-\d{2})\.sql\.gz$/', $file, $match) ? $match[1] : null)
            ->filter()
            ->sort()
            ->values();

        $this->last = $days->isEmpty() ? null : CarbonImmutable::parse($days->last());

        // Today's copy may still be on its way, and nothing is missed before the first one.
        $this->missed = collect(range(self::DAYS, 1))
            ->map(fn (int $ago) => CarbonImmutable::today()->subDays($ago))
            ->filter(fn (CarbonImmutable $day) => $days->isNotEmpty()
                && $day->format('Y-m-d') > $days->first()
                && ! $days->contains($day->format('Y-m-d')))
            ->values();
    }

    /**
     * Null where backups aren't set up (a development copy).
     */
    public static function current(): ?self
    {
        $folder = config('daftar.backup.path');

        return $folder ? new self($folder) : null;
    }

    /**
     * Whether the latest work has no copy: nothing since before yesterday.
     */
    public function isBehind(): bool
    {
        return ! $this->last || $this->last->lt(CarbonImmutable::yesterday());
    }
}
