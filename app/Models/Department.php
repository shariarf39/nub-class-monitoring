<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use \App\Models\Concerns\LogsActivity;

    protected $fillable = ['code', 'name', 'shift', 'color', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(RoomAllocation::class);
    }

    /** Readable text colour (black/white) on top of the department colour. */
    public function textColor(): string
    {
        return self::contrastFor($this->color);
    }

    public static function contrastFor(?string $hex): string
    {
        $hex = ltrim((string) $hex, '#');
        if (strlen($hex) !== 6) {
            return '#fff';
        }
        [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160 ? '#111827' : '#ffffff';
    }

    public function badge(): string
    {
        return sprintf(
            '<span class="badge" style="background:%s;color:%s">%s</span>',
            e($this->color), $this->textColor(), e($this->code)
        );
    }

    public function activityLabel(): string
    {
        return $this->code.' — '.$this->name;
    }
}
