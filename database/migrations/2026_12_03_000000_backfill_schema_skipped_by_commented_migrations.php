<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Catch-up for databases migrated while three earlier migrations were
| commented out ("column already exists"): on such a database those
| migrations are recorded as run but created nothing. Everything here is
| guarded, so it is a no-op where the schema is already complete.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('personal_access_tokens')) {
            Schema::create('personal_access_tokens', function (Blueprint $table) {
                $table->id();
                $table->morphs('tokenable');
                $table->text('name');
                $table->string('token', 64)->unique();
                $table->text('abilities')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();
            });
        }

        Schema::table('attendance_records', function (Blueprint $table) {
            if (! Schema::hasColumn('attendance_records', 'checkin_time')) {
                $table->timestamp('checkin_time')->nullable()->after('participant_id');
            }
            if (! Schema::hasColumn('attendance_records', 'checkout_time')) {
                $table->timestamp('checkout_time')->nullable()->after('checkin_time');
            }
        });

        if (! Schema::hasColumn('pwa_participants', 'username')) {
            Schema::table('pwa_participants', function (Blueprint $table) {
                $table->string('username')->nullable()->after('email');
            });
        }
    }

    public function down(): void
    {
        // Nothing to undo: the schema these columns belong to is owned by the
        // original migrations, which this one only backfills.
    }
};
