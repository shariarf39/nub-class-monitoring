<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomAllocation extends Model
{
    use \App\Models\Concerns\LogsActivity;

    protected $fillable = ['semester_id', 'room_id', 'shift', 'department_id', 'note'];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function activityLabel(): string
    {
        return ($this->room?->label() ?? '?').', '.$this->shift.' shift → '.($this->department?->code ?? 'not allocated');
    }
}
