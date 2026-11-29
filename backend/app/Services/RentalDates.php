<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final readonly class RentalDates
{
    public function __construct(public CarbonImmutable $start, public CarbonImmutable $end) {}

    public static function from(array $data, bool $future = true): self
    {
        $start = self::parse($data['starts_at'], 'starts_at');
        $end = self::parse($data['ends_at'], 'ends_at');
        if (($future && $start->isPast()) || $end->lessThanOrEqualTo($start) || $end->greaterThan($start->addDays(366))) {
            throw ValidationException::withMessages(['ends_at' => 'Choose a future pickup and a later return within 366 days.']);
        }
        return new self($start, $end);
    }

    public static function parse(string $input, string $field): CarbonImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $input)) {
            throw ValidationException::withMessages([$field => 'Use a local date and time.']);
        }
        try {
            $time = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $input, config('autosphere.timezone'));
        } catch (\Exception) {
            $time = null;
        }
        if (!$time || $time->format('Y-m-d\TH:i') !== $input) {
            throw ValidationException::withMessages([$field => 'This date and time is invalid.']);
        }
        return $time->utc();
    }
}
