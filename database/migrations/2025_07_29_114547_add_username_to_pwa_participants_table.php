<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Guarded so it is safe on a database where the column was added by hand.
     */
    public function up(): void
    {
        if (Schema::hasColumn('pwa_participants', 'username')) {
            return;
        }

        Schema::table('pwa_participants', function (Blueprint $table) {
            $table->string('username')->nullable()->after('email');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('pwa_participants', 'username')) {
            Schema::table('pwa_participants', function (Blueprint $table) {
                $table->dropColumn('username');
            });
        }
    }
};
