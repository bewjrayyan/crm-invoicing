<?php

namespace App\Infrastructure\Legacy;

use App\Models\LegacyOption;
use DateTimeZone;
use Illuminate\Support\Carbon;

final class LegacyClock
{
    private ?DateTimeZone $timezone = null;

    public function timezone(): DateTimeZone
    {
        if ($this->timezone !== null) {
            return $this->timezone;
        }

        $configured = trim((string) LegacyOption::query()->where('name', 'default_timezone')->value('value'));
        if ($configured === '' || ! in_array($configured, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            $configured = (string) config('app.timezone', 'UTC');
        }

        return $this->timezone = new DateTimeZone($configured);
    }

    public function now(): Carbon
    {
        return Carbon::now($this->timezone());
    }

    public function atLocalMinute(string $value): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d\TH:i', $value, $this->timezone());
    }
}
