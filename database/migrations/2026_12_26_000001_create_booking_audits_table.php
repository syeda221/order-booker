<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit trail for booking edits (FRD BK-04: who, when, before & after values).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('booking_audits')) {
            Schema::create('booking_audits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('distributor_id')->index();
                $table->unsignedBigInteger('booking_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('action', 40)->default('updated');
                $table->json('before_data')->nullable();
                $table->json('after_data')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_audits');
    }
};
