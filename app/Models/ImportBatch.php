<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    public const FORMATS = [
        'auto' => 'Auto-detect',
        'grid' => 'Room × Slot grid (CSE style: day blocks, Course / Section / Faculty per slot)',
        'period' => 'Room × Period grid (ECSE style: "CSE 4351-9B #FZA" per cell, one day per sheet)',
        'flat' => 'Flat list (template: day, start, end, room, course, section, faculty …)',
    ];

    protected $fillable = [
        'semester_id', 'department_id', 'user_id', 'format', 'filename', 'day_override',
        'rows_imported', 'rows_skipped', 'warnings',
    ];

    protected $casts = ['warnings' => 'array'];

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class);
    }
}
