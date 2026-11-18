<?php

use App\Enums\StatusDefault;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The churches and chapels a parish serves away from its own church. A parish
 * without any simply has no rows, and every outstation feature stays out of
 * sight until one is published.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outstations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('address')->nullable();
            $table->string('in_charge')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('description')->nullable();
            $table->string('image', 500)->nullable();
            $table->string('map_embed', 1000)->nullable();
            $table->unsignedInteger('flow_order')->default(0);
            $table->boolean('status')->default(StatusDefault::INACTIVE)->index();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outstations');
    }
};
