<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Filtre du socle : une date seule ou deux dates séparées par « To ». */
final class DateRange
{
    /** @return array{0:string,1:string}|null */
    public static function parse(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value) || ! preg_match('/^\s*(\d{4}-\d{2}-\d{2})(?:\s+To\s+(\d{4}-\d{2}-\d{2}))?\s*$/D', $value, $matches)) {
            throw ValidationException::withMessages(['date' => __('validation.date_range')]);
        }

        $from = $matches[1];
        $to = $matches[2] ?? $from;
        if (Validator::make(['from' => $from, 'to' => $to], [
            'from' => ['date_format:Y-m-d'], 'to' => ['date_format:Y-m-d', 'after_or_equal:from'],
        ])->fails()) {
            throw ValidationException::withMessages(['date' => __('validation.date_range')]);
        }

        return [Carbon::parse($from)->startOfDay()->toDateTimeString(), Carbon::parse($to)->endOfDay()->toDateTimeString()];
    }
}
