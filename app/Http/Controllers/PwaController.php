<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/** What lets the site be installed on a phone like an app. */
class PwaController extends Controller
{
	public function manifest()
	{
		return response()->json([
			'name' => 'SMNHS Attendance',
			'short_name' => 'SMNHS',
			'description' => 'QR code attendance for employees and learners of ' . config('app.name') . '.',
			'id' => '/home',
			'start_url' => '/home',
			'scope' => '/',
			'display' => 'standalone',
			'orientation' => 'portrait',
			'background_color' => '#ffffff',
			'theme_color' => '#4e73df',
			'icons' => [
				['src' => asset('icons/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
				['src' => asset('icons/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
				['src' => asset('icons/maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
			],
		], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES);
	}

	/** Where the installed app opens: each person's own start page. */
	public function home(Request $request)
	{
		$user = $request->user();

		return redirect($user ? $user->homeUrl() : route('login'));
	}
}
