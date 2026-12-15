<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prepares the database for the QR scanner app.
 */
return new class extends Migration
{
    public function up()
    {
        // Users are keyed by username (a string), but Sanctum's default tokens
        // table stores a numeric owner id, so no token could ever be issued.
        // The table has never been usable, so it is safe to recreate.
        Schema::dropIfExists('personal_access_tokens');
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('tokenable_type');
            $table->string('tokenable_id');
            $table->index(['tokenable_type', 'tokenable_id']);
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        // The original attendances migration made idattend a plain primary key,
        // so new rows could not be inserted without picking an id by hand.
        if (DB::getDriverName() === 'mysql' && Schema::hasColumn('attendances', 'idattend')) {
            DB::statement('ALTER TABLE attendances MODIFY idattend BIGINT UNSIGNED NOT NULL AUTO_INCREMENT');
        }
    }

    public function down()
    {
        Schema::dropIfExists('personal_access_tokens');
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }
};
