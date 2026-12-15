<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Roles, deactivating instead of deleting, replaceable QR cards, per-person
 * schedules, holidays, leave, scan corrections, DTR sign-off, enrolled scanner
 * devices, a scan log and an audit trail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            // split: morning and afternoon sessions (four scans a day);
            // straight: one shift with one time in and one time out, which may end the next day.
            $table->string('type', 10)->default('split');
            $table->string('am_in', 5)->nullable();
            $table->string('am_out', 5)->nullable();
            $table->string('pm_in', 5)->nullable();
            $table->string('pm_out', 5)->nullable();
            $table->string('shift_start', 5)->nullable();
            $table->string('shift_end', 5)->nullable();
            $table->string('workdays', 20)->default('1,2,3,4,5');
            $table->timestamps();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('active')->default(true);
            $table->timestamp('deactivated_at')->nullable();
            $table->unsignedInteger('card_version')->default(1);
            $table->foreignId('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('disabled_at')->nullable();
        });
        // Roles are now Admin, Timekeeper and Employee.
        DB::table('users')->where('role', '!=', 'Admin')->update(['role' => 'Employee']);

        Schema::table('attendances', function (Blueprint $table) {
            $table->string('edited_by', 100)->nullable();
            $table->string('edit_reason', 255)->nullable();
            $table->timestamp('edited_at')->nullable();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('name', 150);
            // null = whole day; 'am' or 'pm' = only that half (e.g. classes suspended in the afternoon).
            $table->string('half', 2)->nullable();
            $table->timestamps();
            $table->index('date');
        });

        Schema::create('leaves', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('idemp');
            $table->foreign('idemp')->references('id')->on('employees')->cascadeOnUpdate();
            $table->string('type', 60);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('half', 2)->nullable();
            $table->text('notes')->nullable();
            $table->string('created_by', 100)->nullable();
            $table->timestamps();
            $table->index(['idemp', 'start_date']);
        });

        Schema::create('dtr_signoffs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('idemp');
            $table->foreign('idemp')->references('id')->on('employees')->cascadeOnUpdate();
            $table->char('month', 7); // YYYY-MM
            $table->timestamp('certified_at')->nullable();
            $table->string('verified_by', 100)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['idemp', 'month']);
        });

        Schema::create('scanner_devices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('created_by', 100)->nullable();
            $table->string('setup_code_hash', 64)->nullable();
            $table->timestamp('setup_expires_at')->nullable();
            $table->timestamp('enrolled_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('scan_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scanner_device_id')->nullable()->constrained('scanner_devices')->nullOnDelete();
            $table->unsignedBigInteger('idemp')->nullable();
            $table->uuid('client_id')->nullable()->unique();
            $table->string('status', 20);
            $table->string('slot', 10)->nullable();
            $table->unsignedBigInteger('attendance_id')->nullable();
            $table->dateTime('scanned_at');
            $table->boolean('offline')->default(false);
            $table->timestamp('undone_at')->nullable();
            // The JSON answer sent to the scanner, replayed if it sends the same scan again.
            $table->json('response')->nullable();
            $table->timestamps();
            $table->index(['idemp', 'scanned_at']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor', 120)->nullable();
            $table->string('action', 60);
            $table->string('subject_type', 40)->nullable();
            $table->string('subject_id', 40)->nullable();
            $table->string('summary', 255);
            $table->json('changes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });

        // Scanner tokens used to belong to admin users; devices now own them.
        DB::table('personal_access_tokens')->where('tokenable_type', 'App\\Models\\user')->delete();
        DB::table('personal_access_tokens')->where('tokenable_type', 'App\\Models\\User')->delete();
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('scan_logs');
        Schema::dropIfExists('scanner_devices');
        Schema::dropIfExists('dtr_signoffs');
        Schema::dropIfExists('leaves');
        Schema::dropIfExists('holidays');

        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['edited_by', 'edit_reason', 'edited_at']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('disabled_at');
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('schedule_id');
            $table->dropColumn(['active', 'deactivated_at', 'card_version']);
        });
        Schema::dropIfExists('schedules');
    }
};
