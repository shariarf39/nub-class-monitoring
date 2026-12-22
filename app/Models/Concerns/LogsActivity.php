<?php

namespace App\Models\Concerns;

use App\Support\Activity;

/**
 * Records create / change / delete of the model in the activity log.
 * A model may define activityLabel() (how it reads in the log) and activityAction(array $changes) (e.g. "approved").
 */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(function ($m) {
            Activity::log('created', 'Created '.$m->activityName().': '.$m->activityLabel(), $m, ['_new' => Activity::snapshot($m)]);
        });
        static::updated(function ($m) {
            $changes = Activity::diff($m);
            if (! $changes) {
                return;
            }
            $action = method_exists($m, 'activityAction') ? ($m->activityAction($changes) ?? 'updated') : 'updated';
            $verb = $action === 'updated' ? 'Changed' : ucfirst($action);
            Activity::log($action, $verb.' '.$m->activityName().': '.$m->activityLabel(), $m, $changes);
        });
        static::deleted(function ($m) {
            Activity::log('deleted', 'Deleted '.$m->activityName().': '.$m->activityLabel(), $m, ['_old' => Activity::snapshot($m)]);
        });
    }

    public function activityName(): string
    {
        return strtolower(\App\Models\ActivityLog::SUBJECTS[class_basename($this)] ?? class_basename($this));
    }

    public function activityLabel(): string
    {
        return '#'.$this->getKey();
    }
}
