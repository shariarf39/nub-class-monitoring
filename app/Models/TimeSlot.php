<?php

namespace App\Models;

use App\Support\Time;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class TimeSlot extends Model
{
    use \App\Models\Concerns\LogsActivity;

    protected $fillable = ['label', 'start_time', 'end_time', 'shift', 'sort'];

    public static function ordered(?string $shift = null): Collection
    {
        return static::query()
            ->when($shift && $shift !== 'all', fn ($q) => $q->where('shift', $shift))
            ->orderBy('sort')->orderBy('start_time')->get();
    }

    public function startMinutes(): int
    {
        return Time::toMinutes($this->start_time);
    }

    public function endMinutes(): int
    {
        return Time::toMinutes($this->end_time);
    }

    public function range(): string
    {
        return Time::range($this->start_time, $this->end_time);
    }

    public function activityLabel(): string
    {
        return $this->label.' ('.$this->range().')';
    }
}
