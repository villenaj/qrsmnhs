<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

/**
 * The change history: who did what to which record, and when.
 */
class Audit
{
    /** Set for actions taken by a scanner device or a console command. */
    private static ?string $actorOverride = null;

    public static function as(?string $actor, callable $callback)
    {
        $previous = self::$actorOverride;
        self::$actorOverride = $actor;
        try {
            return $callback();
        } finally {
            self::$actorOverride = $previous;
        }
    }

    public static function record(string $action, string $summary, ?string $subjectType = null, $subjectId = null, ?array $changes = null): AuditLog
    {
        return AuditLog::create([
            'actor' => self::$actorOverride ?? Auth::user()?->username ?? (app()->runningInConsole() ? 'command line' : null),
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId === null ? null : (string) $subjectId,
            'summary' => mb_substr($summary, 0, 255),
            'changes' => $changes,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    /**
     * Before/after values of the attributes that changed, for a model about to be saved.
     */
    public static function diff(array $before, array $after, array $hidden = []): array
    {
        $changes = [];
        foreach ($after as $key => $value) {
            $old = $before[$key] ?? null;
            if ((string) $old !== (string) $value) {
                $changes[$key] = in_array($key, $hidden, true)
                    ? ['from' => '(hidden)', 'to' => '(hidden)']
                    : ['from' => $old, 'to' => $value];
            }
        }

        return $changes;
    }
}
