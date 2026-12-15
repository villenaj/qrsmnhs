<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grace periods and flexible arrival on schedules, leave requests from
 * employees, and two-step sign-in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            // Arrivals up to this many minutes after the start aren't late.
            $table->unsignedSmallInteger('grace_minutes')->default(0)->after('workdays');
            // Flexible hours: arrive any time until this (H:i) and work the scheduled hours.
            $table->string('flex_until', 5)->nullable()->after('grace_minutes');
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('idemp');
            $table->foreign('idemp')->references('id')->on('employees')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('type', 60);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('half', 2)->nullable();
            $table->text('reason')->nullable();
            // pending, approved, rejected or cancelled
            $table->string('status', 10)->default('pending');
            $table->string('decided_by', 120)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('leave_id')->nullable()->constrained('leaves')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'start_date']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            // The last code's time step, so one code can't be used twice.
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step']);
        });
        Schema::dropIfExists('leave_requests');
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropColumn(['grace_minutes', 'flex_until']);
        });
    }
};
