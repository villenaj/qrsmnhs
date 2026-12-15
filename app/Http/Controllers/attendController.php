<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use App\Models\attendance;
use App\Models\employee;
use App\Support\DtrCalculator;
use Illuminate\Support\Facades\DB;
use Session;

use Carbon\Carbon;

class attendController extends Controller
{
    //
    /**
     * Today's scans.
     */
    public function morning() {
        $today = Carbon::today();

        return view('attendance.list', [
            'title' => "Today's attendance",
            'subtitle' => $today->format('l, F j, Y'),
            'rows' => $this->scans()->whereDate('a.date', $today)->orderBy('e.lastname')->orderBy('e.firstname')->get(),
            'showDate' => false,
            'month' => null,
        ]);
    }

    /**
     * Every scan in a month (?month=YYYY-MM, default this month).
     */
    public function afternoon(Request $request) {
        $month = $this->month($request);

        return view('attendance.list', [
            'title' => 'Monthly attendance',
            'subtitle' => $month->format('F Y'),
            'rows' => $this->scans()
                ->whereYear('a.date', $month->year)
                ->whereMonth('a.date', $month->month)
                ->orderByDesc('a.date')
                ->orderBy('e.lastname')
                ->orderBy('e.firstname')
                ->get(),
            'showDate' => true,
            'month' => $month->format('Y-m'),
        ]);
    }

    private function scans() {
        return DB::table('attendances as a')
            ->join('employees as e', 'a.idemp', '=', 'e.id')
            ->select('a.date', 'a.amin', 'a.amout', 'a.pmin', 'a.pmout', 'e.id as idemp', 'e.firstname', 'e.lastname');
    }

    public function dtr(Request $request) {
        $emps = employee::orderBy('lastname')->get();
        return view('/dtr')->with('emps', $emps)->with('month', $this->month($request)->format('Y-m'));
    }

    /**
     * One employee's DTR for a month (?month=YYYY-MM), loaded into the DTR page.
     */
    public function dtrRecord(Request $request, DtrCalculator $dtr, $id) {
        $month = $this->month($request);
        $record = $dtr->month(employee::findOrFail($id), $month->year, $month->month);
        return view('partials.dtr-record')->with('record', $record)->with('printable', false);
    }

    /**
     * Printable page of the same DTR.
     */
    public function dtrPrint(Request $request, DtrCalculator $dtr, $id) {
        $month = $this->month($request);
        $record = $dtr->month(employee::findOrFail($id), $month->year, $month->month);
        return view('dtr-print')->with('record', $record);
    }

    private function month(Request $request): Carbon {
        $value = $request->query('month');
        if (is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value)) {
            return Carbon::createFromFormat('Y-m-d', "$value-01")->startOfDay();
        }
        return Carbon::today()->startOfMonth();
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
                    'time' => date('g:i A', strtotime($row->$column)),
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
            ->orderBy('e.lastname')
            ->orderBy('e.firstname')
            ->get();

        return view('partials.attendancestatus')->with('rows', $rows);
    }
}
