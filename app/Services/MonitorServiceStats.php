<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class MonitorServiceStats
{
    public ?Carbon $first = null;

    public ?Carbon $last = null;

    public int $count = 0;

    public int $total = 0;

    public int $up = 0;

    /** @var array<string, array{count: int, up: int, maintenance: int, measured: int}> */
    public array $days = [];

    public function addDay(string $day, Carbon $first, Carbon $last, int $total, int $maintenance, int $up): void
    {
        $this->first ??= $first;
        $this->last = $last;
        $this->total += $total;
        $this->count += $total - $maintenance;
        $this->up += $up;
        $this->days[$day] = [
            'count' => $total,
            'maintenance' => $maintenance,
            'measured' => $total - $maintenance,
            'up' => $up,
        ];
    }
}
