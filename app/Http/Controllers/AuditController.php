<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditController extends Controller
{
	public function index(Request $request)
	{
		$query = AuditLog::query()->latest('id');

		if ($search = trim((string) $request->query('q'))) {
			$query->where(fn ($q) => $q->where('summary', 'like', "%$search%")
				->orWhere('actor', 'like', "%$search%")
				->orWhere('subject_id', $search));
		}
		if ($type = $request->query('type')) {
			$query->where('action', 'like', $type . '.%');
		}

		return view('audit', [
			'entries' => $query->paginate(50)->withQueryString(),
			'search' => $search,
			'type' => $type,
			'types' => ['employee' => 'Employees', 'attendance' => 'Corrections', 'leave' => 'Leave', 'holiday' => 'Holidays', 'dtr' => 'DTR sign-off',
				'schedule' => 'Schedules', 'user' => 'Users', 'device' => 'Scanner devices', 'scan' => 'Scans undone', 'event' => 'Events', 'backup' => 'Backups'],
		]);
	}
}
