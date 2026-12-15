<?php

namespace App\Http\Controllers;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

abstract class Controller
{
    /**
     * Runs a form action from the DTR page. If it fails validation, goes back to
     * the same employee and month (forms send the month being viewed as "month").
     *
     * Nobody changes or verifies their own DTR, admins included: another
     * timekeeper or administrator does it, so no one can approve their own record.
     */
    protected function onDtr(Request $request, $employeeId, Closure $action)
    {
        try {
            if (self::isOwnDtr($request->user(), $employeeId)) {
                throw ValidationException::withMessages([
                    'employee' => 'You can\'t change or verify your own DTR. Ask another timekeeper or an administrator.',
                ]);
            }

            return $action();
        } catch (ValidationException $e) {
            $month = $request->input('month');

            return redirect()->route('dtr', [
                'employee' => $employeeId,
                'month' => is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month) ? $month : now()->format('Y-m'),
            ])->withErrors($e->errors())->withInput();
        }
    }

    public static function isOwnDtr($user, $employeeId): bool
    {
        return $user && $user->idemp !== null && (string) $user->idemp === (string) $employeeId;
    }
}
