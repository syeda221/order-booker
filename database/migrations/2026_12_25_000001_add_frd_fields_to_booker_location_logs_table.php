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
            if (! Schema::hasColumn('booker_location_logs', 'client_uuid')) {
                $table->string('client_uuid', 64)->nullable()->unique()->after('booker_user_id');
            }
            if (! Schema::hasColumn('booker_location_logs', 'heading')) {
                $table->decimal('heading', 6, 2)->nullable()->after('speed');
            }
            if (! Schema::hasColumn('booker_location_logs', 'battery')) {
                $table->unsignedTinyInteger('battery')->nullable()->after('heading');
            }
            if (! Schema::hasColumn('booker_location_logs', 'is_mock')) {
                $table->boolean('is_mock')->default(false)->index()->after('battery');
            }
            if (! Schema::hasColumn('booker_location_logs', 'is_rejected')) {
                $table->boolean('is_rejected')->default(false)->index()->after('is_mock');
            }
            if (! Schema::hasColumn('booker_location_logs', 'reject_reason')) {
                $table->string('reject_reason', 64)->nullable()->after('is_rejected');
            }
            if (! Schema::hasColumn('booker_location_logs', 'device_time')) {
                $table->timestamp('device_time')->nullable()->after('recorded_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('booker_location_logs')) {
            return;
        }

        Schema::table('booker_location_logs', function (Blueprint $table) {
            $cols = ['client_uuid', 'heading', 'battery', 'is_mock', 'is_rejected', 'reject_reason', 'device_time'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('booker_location_logs', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
