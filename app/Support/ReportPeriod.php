<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The week or month a report covers. A week runs from Saturday to Friday.
 */
final class ReportPeriod
{
    public const WEEK = 'week';

    public const MONTH = 'month';

    private function __construct(
        public readonly string $kind,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
    ) {}

    /**
     * The week that contains a day.
     */
    public static function week(CarbonInterface $day): self
    {
        $start = CarbonImmutable::parse($day)->startOfWeek(CarbonInterface::SATURDAY);

        return new self(self::WEEK, $start, $start->addDays(6)->endOfDay());
    }

    /**
     * The month that contains a day.
     */
    public static function month(CarbonInterface $day): self
    {
        $day = CarbonImmutable::parse($day);

        return new self(self::MONTH, $day->startOfMonth(), $day->endOfMonth());
    }

    public function previous(): self
    {
        return $this->containing($this->start->subDay());
    }

    public function next(): self
    {
        return $this->containing($this->end->addDay());
    }

    /**
     * Whether today falls in it, so it is not over yet.
     */
    public function isCurrent(): bool
    {
        return today()->betweenIncluded($this->start, $this->end);
    }

    /**
     * What to compare it with: the whole period before it, or only as many
     * days of that one as have passed when this one is not over yet. Half a
     * month against a full one would always look like a drop.
     */
    public function comparison(): self
    {
        $before = $this->previous();

        if (! $this->isCurrent()) {
            return $before;
        }

        $daysPassed = (int) $this->start->diffInDays(today());
        $end = $before->start->addDays($daysPassed)->endOfDay();

        return new self($this->kind, $before->start, $end->min($before->end));
    }

    /**
     * Every day in it, in order.
     *
     * @return Collection<int, CarbonImmutable>
     */
    public function days(): Collection
    {
        $days = collect();

        for ($day = $this->start; $day->lte($this->end); $day = $day->addDay()) {
            $days->push($day);
        }

        return $days;
    }

    /**
     * «ديسمبر 2026» for a whole month, «من 19 إلى 25 ديسمبر» otherwise.
     */
    public function label(): string
    {
        if ($this->kind === self::MONTH && $this->end->isSameDay($this->start->endOfMonth())) {
            return $this->start->translatedFormat('F Y');
        }

        if ($this->start->isSameDay($this->end)) {
            return $this->start->translatedFormat('j F');
        }

        $from = $this->start->isSameMonth($this->end) ? 'j' : 'j F';

        return 'من '.$this->start->translatedFormat($from).' إلى '.$this->end->translatedFormat('j F');
    }

    private function containing(CarbonImmutable $day): self
    {
        return $this->kind === self::WEEK ? self::week($day) : self::month($day);
    }
}
