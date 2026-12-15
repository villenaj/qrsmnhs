<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use App\Models\attendance;
use App\Models\employee;
use Illuminate\Support\Facades\DB;
use Session;

use Carbon\Carbon;

class attendController extends Controller
{
    //
    public function morning() {
        $today = date('Y-m-d');
        $mornings = attendance::where('date', $today)->get();
        $employees = [];
        foreach ($mornings as $morning) {
            $employee = employee::where('id', $morning->idemp)->first();
            $employees[] = $employee;
        }
        return view('/attendance/morning')->with('mornings', $mornings)->with('employees', $employees);
    }

    public function afternoon() {
        $current_month = date('Y-m');
        $afternoons = attendance::where('date', 'LIKE', "$current_month%")->get();
        $employees = [];
        foreach ($afternoons as $afternoon) {
            $employee = employee::where('id', $afternoon->idemp)->first();
            $employees[] = $employee;
        }
        return view('/attendance/afternoon')->with('afternoons', $afternoons)->with('employees', $employees);
    }

    public function dtr() {
        $today = Carbon::now();

        if ($today->isWeekend()) {
            // do something if today is a weekend day
        } else {
            // do something if today is not a weekend day
        }
        $dtrs = attendance::all();
        $emps = employee::all();
        $employees = [];
        foreach ($dtrs as $dtr) {
            $employee = employee::where('id', $dtr->idemp)->first();
            $employees[] = $employee;
        }
        return view('/dtr')->with('dtrs', $dtrs)->with('employees', $employees)->with('emps', $emps);
    }

    /**
     * Today's arrivals and departures for the dashboard (refreshed by AJAX).
     */
    public function recent() {
        $rows = DB::table('attendances as a')
            ->join('employees as e', 'a.idemp', '=', 'e.id')
            ->whereDate('a.date', date('Y-m-d'))
            ->select('a.amin', 'a.amout', 'a.pmin', 'a.pmout', 'e.firstname', 'e.lastname')
            ->get();

        // Same order as before: PM out, PM in, AM out, AM in, each newest first.
        $entries = [];
        foreach (['pmout' => 'Departed', 'pmin' => 'Arrived', 'amout' => 'Departed', 'amin' => 'Arrived'] as $column => $status) {
            $group = $rows->whereNotNull($column)->sortByDesc($column);
            foreach ($group as $row) {
                $entries[] = [
                    'name' => $row->firstname . ' ' . $row->lastname,
                    'status' => $status,
                    'time' => date('h:i:s A', strtotime($row->$column)),
                ];
            }
        }

        return view('partials.recentattendance')->with('entries', $entries);
    }

    /**
     * Who has checked in this morning / afternoon (refreshed by AJAX).
     */
    public function status() {
        $rows = DB::table('attendances as a')
            ->join('employees as e', 'a.idemp', '=', 'e.id')
            ->whereDate('a.date', date('Y-m-d'))
            ->select('a.amin', 'a.pmin', 'e.firstname', 'e.lastname')
            ->get();

        return view('partials.attendancestatus')->with('rows', $rows);
    }

    /**
     * Attendance rows for the DTR page, optionally for one employee.
     */
    public function dtrData(Request $request) {
        $query = attendance::query();
        if ($request->filled('idemp')) {
            $query->where('idemp', $request->input('idemp'));
        }
        return response()->json($query->get());
    }
}
