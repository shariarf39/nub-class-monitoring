<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Writes the activity log. Logging never breaks the action it records: errors are reported and skipped.
 */
class Activity
{
    private static int $muted = 0;

    /** Fields never written to the log. */
    public const SECRET = ['password', 'remember_token'];

    /** Fields left out of change lists (noise). */
    public const IGNORED = ['updated_at', 'created_at'];

    public static function log(string $action, string $description, ?Model $subject = null, ?array $changes = null, ?\App\Models\User $user = null): void
    {
        if (self::$muted > 0) {
            return;
        }
        try {
            $user ??= Auth::user();
            $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
            ActivityLog::create([
                'user_id' => $user?->id,
                'user_name' => $user?->name,
                'user_role' => $user?->role,
                'action' => $action,
                'subject_type' => $subject ? class_basename($subject) : null,
                'subject_id' => $subject?->getKey(),
                'description' => mb_substr($description, 0, 500),
                'changes' => $changes ?: null,
                'ip' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Activity log write failed: '.$e->getMessage());
        }
    }

    /** Runs $fn without logging each row (e.g. a routine import), returns its result. */
    public static function muted(callable $fn): mixed
    {
        self::$muted++;
        try {
            return $fn();
        } finally {
            self::$muted--;
        }
    }

    public static function mute(): void
    {
        self::$muted++;
    }

    public static function unmute(): void
    {
        self::$muted = max(0, self::$muted - 1);
    }

    /** [field => [old, new]] of a model's last save, secrets masked. */
    public static function diff(Model $model): array
    {
        $out = [];
        foreach ($model->getChanges() as $field => $new) {
            if (in_array($field, self::IGNORED, true)) {
                continue;
            }
            $old = $model->getOriginal($field);
            if (in_array($field, self::SECRET, true)) {
                $out[$field] = ['(hidden)', '(changed)'];
                continue;
            }
            $out[$field] = [self::plain($old), self::plain($new)];
        }
        return $out;
    }

    /** A model's fields for a create / delete entry, secrets left out. */
    public static function snapshot(Model $model): array
    {
        $out = [];
        foreach ($model->getAttributes() as $field => $v) {
            if (in_array($field, self::SECRET, true) || in_array($field, self::IGNORED, true) || $field === $model->getKeyName()) {
                continue;
            }
            $out[$field] = self::plain($v);
        }
        return $out;
    }

    private static function plain(mixed $v): mixed
    {
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d H:i');
        }
        if (is_array($v) || is_object($v)) {
            return json_encode($v);
        }
        return $v;
    }
}
