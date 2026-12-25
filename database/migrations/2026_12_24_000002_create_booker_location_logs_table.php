<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('booker_location_logs')) {
            Schema::create('booker_location_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('distributor_id')->index();
                $table->unsignedBigInteger('booker_user_id')->index();
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->decimal('accuracy', 8, 2)->nullable();
                $table->decimal('speed', 8, 2)->nullable();
                $table->timestamp('recorded_at')->index();
                $table->timestamps();

                $table->index(['booker_user_id', 'recorded_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booker_location_logs');
    }
};
