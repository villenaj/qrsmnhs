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
     */
    protected function onDtr(Request $request, $employeeId, Closure $action)
    {
        try {
            return $action();
        } catch (ValidationException $e) {
            $month = $request->input('month');

            return redirect()->route('dtr', [
                'employee' => $employeeId,
                'month' => is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month) ? $month : now()->format('Y-m'),
            ])->withErrors($e->errors())->withInput();
        }
    }
}
