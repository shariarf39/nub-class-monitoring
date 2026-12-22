<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Semester extends Model
{
    use \App\Models\Concerns\LogsActivity;

    public const TERMS = ['Spring', 'Summer', 'Fall'];

    protected $fillable = ['term', 'year', 'name', 'start_date', 'end_date', 'is_active', 'notes'];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function schedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(RoomAllocation::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public static function active(): ?self
    {
        return static::where('is_active', true)->first() ?? static::orderByDesc('start_date')->first();
    }

    /** Semester chosen in the UI (?semester=ID) or the active one. */
    public static function current(): ?self
    {
        $id = request()->integer('semester') ?: session('semester_id');
        if ($id && ($s = static::find($id))) {
            return $s;
        }
        return static::active();
    }

    public function activate(): void
    {
        static::where('id', '!=', $this->id)->update(['is_active' => false]);
        $this->update(['is_active' => true]);
    }

    /** Teaching week number (1-based); weeks start on the Saturday on/before start_date. */
    public function weekNumber(CarbonInterface $date): int
    {
        $anchor = Carbon::parse($this->start_date)->startOfDay();
        while ($anchor->dayOfWeek !== Carbon::SATURDAY) {
            $anchor->subDay();
        }
        return intdiv((int) $anchor->diffInDays(Carbon::parse($date)->startOfDay(), false), 7) + 1;
    }

    public function weekParity(CarbonInterface $date): string
    {
        return $this->weekNumber($date) % 2 === 1 ? 'odd' : 'even';
    }

    public function contains(CarbonInterface $date): bool
    {
        return $date->between($this->start_date->copy()->startOfDay(), $this->end_date->copy()->endOfDay());
    }

    public function activityLabel(): string
    {
        return (string) $this->name;
    }

    public function activityAction(array $changes): ?string
    {
        return ($changes['is_active'][1] ?? null) ? 'activated' : null;
    }
}
