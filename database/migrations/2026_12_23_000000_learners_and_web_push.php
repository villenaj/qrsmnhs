<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Learners and their gate scans, logins for learners and parents, and phone
 * (web push) notifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('lrn', 12)->unique();
            $table->string('firstname');
            $table->string('middlename')->nullable();
            $table->string('lastname');
            $table->char('sex', 1)->nullable(); // M or F, for SF2
            $table->unsignedTinyInteger('grade_level');
            $table->string('section', 50);
            $table->unsignedBigInteger('adviser_idemp')->nullable();
            $table->foreign('adviser_idemp')->references('id')->on('employees')->cascadeOnUpdate()->nullOnDelete();
            // The learner's own email, for their login. Optional.
            $table->string('email')->nullable()->index();
            $table->string('guardian_name')->nullable();
            // The parent or guardian signs up with this email and is notified of scans.
            $table->string('guardian_email')->nullable()->index();
            $table->string('guardian_phone', 30)->nullable();
            $table->string('image')->nullable();
            $table->unsignedInteger('card_version')->default(1);
            $table->boolean('active')->default(true);
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
            $table->index(['grade_level', 'section']);
        });

        // Each gate scan. Scans alternate arrival, departure, arrival... through the day.
        Schema::create('student_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->dateTime('scanned_at');
            $table->string('direction', 3); // in or out
            $table->timestamps();
            $table->index(['student_id', 'date']);
            $table->index('date');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('idemp')->nullable()->change();
            $table->foreignId('student_id')->nullable()->after('idemp')->constrained()->nullOnDelete();
            // Parents: also email each arrival and departure (phone notifications are the default).
            $table->boolean('notify_by_email')->default(false);
        });

        Schema::table('scan_logs', function (Blueprint $table) {
            $table->foreignId('student_id')->nullable()->after('idemp')->constrained()->nullOnDelete();
            $table->unsignedBigInteger('student_scan_id')->nullable()->after('attendance_id');
        });

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('username');
            $table->foreign('username')->references('username')->on('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->string('public_key');
            $table->string('auth_token');
            $table->string('content_encoding', 20)->default('aes128gcm');
            $table->string('device')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');

        Schema::table('scan_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('student_id');
            $table->dropColumn('student_scan_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('student_id');
            $table->dropColumn('notify_by_email');
        });

        Schema::dropIfExists('student_scans');
        Schema::dropIfExists('students');
    }
};
