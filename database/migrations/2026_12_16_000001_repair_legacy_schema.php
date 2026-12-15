<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brings a database created by the original (2022) migrations in line with
 * what the code expects. The original migrations were corrected in place, so
 * a new database already matches; every step here checks first and does
 * nothing if the database is already right.
 */
return new class extends Migration
{
    public function up(): void
    {
        // events: "desctiption" was a typo for "description".
        if (Schema::hasColumn('events', 'desctiption') && !Schema::hasColumn('events', 'description')) {
            Schema::table('events', fn (Blueprint $table) => $table->renameColumn('desctiption', 'description'));
        }

        // events: the key was "idevent" with no auto-increment; the code uses "id".
        if (Schema::hasColumn('events', 'idevent') && !Schema::hasColumn('events', 'id')) {
            Schema::table('events', fn (Blueprint $table) => $table->renameColumn('idevent', 'id'));
            if (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE events MODIFY id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT');
            }
        }

        // events: descriptions can be longer than a short text column allows.
        Schema::table('events', fn (Blueprint $table) => $table->text('description')->change());

        // employees: middle name and photo are optional in the forms.
        Schema::table('employees', function (Blueprint $table) {
            $table->string('middlename')->nullable()->change();
            $table->string('image')->nullable()->change();
        });

        // employees: phone was a number column, which dropped the leading 0 of
        // 09xx numbers. Store it as text and put the 0 back.
        if (Schema::getColumnType('employees', 'phone') !== 'varchar') {
            Schema::table('employees', fn (Blueprint $table) => $table->string('phone', 11)->change());
            DB::table('employees')->whereRaw('LENGTH(phone) = 10')->update(['phone' => DB::raw("CONCAT('0', phone)")]);
        }
    }

    public function down(): void
    {
        // Nothing to undo: these are corrections, and the old shapes broke the app.
    }
};
