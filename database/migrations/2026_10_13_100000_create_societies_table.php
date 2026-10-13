<?php

use App\Enums\SocietyGroupEnum;
use App\Enums\StatusDefault;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('societies', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('slug')->unique();
            $table->string('society_group', 30)->default(SocietyGroupEnum::SOCIETY)->index();

            $table->string('summary')->nullable();
            $table->text('description')->nullable();
            $table->string('meeting_schedule')->nullable();

            // A public route to the society - an office email, a desk at the parish
            // office. Never an officer's private phone number.
            $table->string('public_contact')->nullable();

            $table->string('image')->nullable();
            $table->unsignedInteger('flow_order')->default(0);

            // Deactivated rather than deleted: allocations and members point here.
            $table->boolean('status')->default(StatusDefault::ACTIVE)->index();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('societies');
    }
};
