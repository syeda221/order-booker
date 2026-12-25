<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('booker_location_logs')) {
            return;
        }

        Schema::table('booker_location_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('booker_location_logs', 'is_charging')) {
                $table->boolean('is_charging')->default(false)->after('battery');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('booker_location_logs')) {
            return;
        }

        Schema::table('booker_location_logs', function (Blueprint $table) {
            if (Schema::hasColumn('booker_location_logs', 'is_charging')) {
                $table->dropColumn('is_charging');
            }
        });
    }
};
