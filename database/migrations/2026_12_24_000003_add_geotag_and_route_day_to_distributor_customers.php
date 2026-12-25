<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('distributor_customers')) {
            Schema::table('distributor_customers', function (Blueprint $table) {
                if (! Schema::hasColumn('distributor_customers', 'latitude')) {
                    $table->decimal('latitude', 10, 7)->nullable()->after('address');
                }
                if (! Schema::hasColumn('distributor_customers', 'longitude')) {
                    $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
                }
                if (! Schema::hasColumn('distributor_customers', 'location_locked_at')) {
                    $table->timestamp('location_locked_at')->nullable()->after('longitude');
                }
                if (! Schema::hasColumn('distributor_customers', 'route_day')) {
                    $table->string('route_day', 15)->nullable()->index()->after('location_locked_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('distributor_customers')) {
            Schema::table('distributor_customers', function (Blueprint $table) {
                $drops = [];
                foreach (['latitude', 'longitude', 'location_locked_at', 'route_day'] as $col) {
                    if (Schema::hasColumn('distributor_customers', $col)) {
                        $drops[] = $col;
                    }
                }
                if (! empty($drops)) {
                    $table->dropColumn($drops);
                }
            });
        }
    }
};
