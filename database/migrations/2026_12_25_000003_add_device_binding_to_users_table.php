<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'registered_device_id')) {
                $table->string('registered_device_id', 128)->nullable()->after('remember_token');
            }
            if (! Schema::hasColumn('users', 'device_reset_requested')) {
                $table->boolean('device_reset_requested')->default(false)->after('registered_device_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'registered_device_id')) {
                $table->dropColumn('registered_device_id');
            }
            if (Schema::hasColumn('users', 'device_reset_requested')) {
                $table->dropColumn('device_reset_requested');
            }
        });
    }
};
