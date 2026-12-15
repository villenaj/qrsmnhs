<?php

namespace App\Http\Controllers;

use App\Models\ScanLog;
use App\Models\ScannerDevice;
use App\Support\Audit;
use Illuminate\Http\Request;

/**
 * Phones and tablets allowed to scan. Each is added here, which shows a one-time
 * code to type into the scanner app. No one's password goes on the device.
 */
class ScannerDeviceController extends Controller
{
	public const CODE_MINUTES = 15;

	public function index()
	{
		return view('scanner-devices', [
			'devices' => ScannerDevice::whereNull('revoked_at')->orderBy('name')->get(),
			'removed' => ScannerDevice::whereNotNull('revoked_at')->orderByDesc('revoked_at')->limit(10)->get(),
			'scans' => ScanLog::with(['device', 'employee'])->latest('id')->limit(100)->get(),
			'newCode' => session('setup_code'),
		]);
	}

	public function store(Request $request)
	{
		$name = $request->validate(['name' => ['required', 'string', 'max:100']])['name'];
		$device = ScannerDevice::create(['name' => $name, 'created_by' => $request->user()->username]);
		Audit::record('device.added', "Added scanner device \"{$device->name}\"", 'device', $device->id);

		return $this->issueCode($device);
	}

	/** A new setup code, for setting the device up again (e.g. after reinstalling the app). */
	public function newCode($id)
	{
		$device = ScannerDevice::whereNull('revoked_at')->findOrFail($id);
		$device->tokens()->delete();
		Audit::record('device.code', "New setup code for scanner device \"{$device->name}\" (it was signed out)", 'device', $device->id);

		return $this->issueCode($device);
	}

	/** Lost or retired device: its access stops immediately. */
	public function revoke($id)
	{
		$device = ScannerDevice::whereNull('revoked_at')->findOrFail($id);
		$device->tokens()->delete();
		$device->setup_code_hash = null;
		$device->revoked_at = now();
		$device->save();
		Audit::record('device.removed', "Removed scanner device \"{$device->name}\"", 'device', $device->id);

		return redirect()->route('devices')->with('message', "Removed {$device->name}. It can no longer scan.");
	}

	private function issueCode(ScannerDevice $device)
	{
		// 8 characters without look-alikes (0/O, 1/I/L), shown as ABCD-EFGH.
		$alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
		$code = '';
		for ($i = 0; $i < 8; $i++) {
			$code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
		}

		$device->setup_code_hash = ScannerDevice::hashCode($code);
		$device->setup_expires_at = now()->addMinutes(self::CODE_MINUTES);
		$device->save();

		return redirect()->route('devices')->with('setup_code', [
			'device' => $device->name,
			'code' => substr($code, 0, 4) . '-' . substr($code, 4),
			// Sessions are stored as JSON, so pass plain text.
			'expires' => $device->setup_expires_at->format('g:i A'),
		]);
	}
}
