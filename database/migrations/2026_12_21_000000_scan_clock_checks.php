<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scans saved on a phone while offline carry the phone's own clock time. These
 * columns keep that time and how far the phone's clock was from the server's
 * when the scan was sent, so the DTR can point out scans worth checking.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scan_logs', function (Blueprint $table) {
            $table->dateTime('device_time')->nullable()->after('scanned_at');
            // Server time minus phone time, in seconds, measured when the scan was sent.
            $table->integer('clock_offset')->nullable()->after('device_time');
        });
    }

    public function down(): void
    {
        Schema::table('scan_logs', function (Blueprint $table) {
            $table->dropColumn(['device_time', 'clock_offset']);
        });
    }
};
