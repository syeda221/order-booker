<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('distributor_shop_bookings')) {
            Schema::table('distributor_shop_bookings', function (Blueprint $table) {
                if (! Schema::hasColumn('distributor_shop_bookings', 'latitude')) {
                    $table->decimal('latitude', 10, 7)->nullable()->after('notes');
                }
                if (! Schema::hasColumn('distributor_shop_bookings', 'longitude')) {
                    $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
                }
                if (! Schema::hasColumn('distributor_shop_bookings', 'gps_captured_at')) {
                    $table->timestamp('gps_captured_at')->nullable()->after('longitude');
                }
            });
        }

        if (! Schema::hasTable('booker_visits')) {
            Schema::create('booker_visits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('distributor_id')->index();
                $table->unsignedBigInteger('booker_user_id')->index();
                $table->unsignedBigInteger('distributor_customer_id')->index();
                $table->date('visit_date')->index();
                $table->string('visit_type', 20)->default('check_in'); // check_in, ordered, no_order
                $table->string('no_order_reason', 100)->nullable();
                $table->text('notes')->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->unsignedBigInteger('booking_id')->nullable()->index();
                $table->timestamp('visited_at')->useCurrent();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booker_visits');

        if (Schema::hasTable('distributor_shop_bookings')) {
            Schema::table('distributor_shop_bookings', function (Blueprint $table) {
                $drops = [];
                foreach (['latitude', 'longitude', 'gps_captured_at'] as $col) {
                    if (Schema::hasColumn('distributor_shop_bookings', $col)) {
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
