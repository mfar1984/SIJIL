<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Guarded so it is safe both on a fresh database and on one where the
     * columns were added by hand before this migration existed.
     */
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            if (! Schema::hasColumn('attendance_records', 'checkin_time')) {
                $table->timestamp('checkin_time')->nullable()->after('participant_id');
            }
            if (! Schema::hasColumn('attendance_records', 'checkout_time')) {
                $table->timestamp('checkout_time')->nullable()->after('checkin_time');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            foreach (['checkout_time', 'checkin_time'] as $col) {
                if (Schema::hasColumn('attendance_records', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
