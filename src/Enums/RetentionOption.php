<?php

namespace VanOns\FilamentFormBuilder\Enums;

use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Str;

/**
 * The "Keep submissions" options that are not a Retention.
 */
enum RetentionOption: string implements HasLabel
{
    case Other = 'other';
    case Forever = 'forever';

    public function getLabel(): string
    {
        return Str::ucfirst(__("filament-form-builder::general.retention.{$this->value}"));
    }
}
