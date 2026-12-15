<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
	public function index()
	{
		$today = Carbon::today();

		return view('welcome', [
			'countday' => DB::table('attendances')->whereDate('date', $today)->count(),
			'countmonth' => DB::table('attendances')->whereYear('date', $today->year)->whereMonth('date', $today->month)->count(),
			'countevent' => DB::table('events')->where('start', '>', Carbon::now())->count(),
			'countemp' => Employee::active()->count(),
		]);
	}
}
