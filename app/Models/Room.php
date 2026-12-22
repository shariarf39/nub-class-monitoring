<?php

namespace App\Models;

use App\Support\RoomCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Room extends Model
{
    use \App\Models\Concerns\LogsActivity;

    protected $fillable = [
        'number', 'building', 'code', 'floor', 'capacity', 'type', 'lab_name',
        'owner_department_id', 'is_active', 'in_capacity', 'notes',
    ];

    protected $casts = ['is_active' => 'boolean', 'in_capacity' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (Room $room) {
            $room->number = strtoupper(trim($room->number));
            if (preg_match('/^S?B\d/', $room->number)) {
                $room->building = 'BASEMENT';
            }
            $room->code = RoomCode::code($room->number, $room->building);
            $room->floor ??= RoomCode::floor($room->number);
        });
    }

    public function ownerDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'owner_department_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(RoomAllocation::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function label(): string
    {
        $b = $this->building === 'TB' ? 'TB' : 'MB';
        return $this->number.' ('.$b.')';
    }

    public function buildingLabel(): string
    {
        return RoomCode::BUILDINGS[$this->building] ?? $this->building;
    }

    public function allocationFor(int $semesterId, string $shift): ?RoomAllocation
    {
        return $this->allocations->first(fn ($a) => $a->semester_id === $semesterId && $a->shift === $shift);
    }

    public function activityLabel(): string
    {
        return $this->label();
    }
}
