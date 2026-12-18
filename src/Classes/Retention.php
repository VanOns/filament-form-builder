<?php

namespace VanOns\FilamentFormBuilder\Classes;

use Carbon\CarbonInterface;
use InvalidArgumentException;
use VanOns\FilamentFormBuilder\Enums\RetentionUnit;

/**
 * How long submissions are kept before they are deleted: a number of days or of months.
 */
class Retention
{
    protected static bool $hasWarnedAboutMonths = false;

    public function __construct(
        public readonly int $amount,
        public readonly RetentionUnit $unit,
    ) {
    }

    public static function days(int $days): self
    {
        return new self($days, RetentionUnit::Days);
    }

    public static function months(int $months): self
    {
        return new self($months, RetentionUnit::Months);
    }

    /**
     * Days win over months when both are set; 0 or nothing keeps the submissions.
     */
    public static function from(mixed $days, mixed $months): ?self
    {
        if (filled($days)) {
            return (int) $days > 0 ? self::days((int) $days) : null;
        }

        return filled($months) && (int) $months > 0 ? self::months((int) $months) : null;
    }

    public static function fromConfig(): ?self
    {
        $months = config('filament-form-builder.retention_months');

        if (filled($months) && ! self::$hasWarnedAboutMonths) {
            self::$hasWarnedAboutMonths = true;

            trigger_error('The filament-form-builder.retention_months config is deprecated, set retention_days instead.', E_USER_DEPRECATED);
        }

        return self::from(config('filament-form-builder.retention_days'), $months);
    }

    /**
     * From a key like "days:28", as getKey() gives it.
     */
    public static function fromKey(string $key): self
    {
        [$unit, $amount] = array_pad(explode(':', $key, 2), 2, null);

        if (($unit = RetentionUnit::tryFrom((string) $unit)) === null || ! ctype_digit((string) $amount) || (int) $amount < 1) {
            throw new InvalidArgumentException("[{$key}] is not a retention, such as days:28 or months:6.");
        }

        return new self((int) $amount, $unit);
    }

    public function getKey(): string
    {
        return "{$this->unit->value}:{$this->amount}";
    }

    public function getLabel(): string
    {
        return trans_choice("filament-form-builder::general.retention.{$this->unit->value}", $this->amount, ['count' => $this->amount]);
    }

    /**
     * Submissions sent before this moment are past the retention.
     */
    public function cutoff(): CarbonInterface
    {
        return match ($this->unit) {
            RetentionUnit::Days => now()->subDays($this->amount),
            RetentionUnit::Months => now()->subMonthsNoOverflow($this->amount),
        };
    }
}
