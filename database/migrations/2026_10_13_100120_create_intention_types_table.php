<?php

use App\Enums\MassPricingEnum;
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
        // Thanksgiving, repose of the soul, special intention - and how each is priced.
        // Starts empty and inactive: offering rules are the parish's decision.
        Schema::create('intention_types', function (Blueprint $table) {
            $table->id();

            $table->string('name');
            $table->string('slug')->unique();

            // Guidance on wording shown to the offerer - not a fee schedule.
            $table->text('guidance')->nullable();

            $table->string('pricing_mode', 20)->default(MassPricingEnum::FREE);

            // Minor units. The per-Mass rate, the fixed amount or the voluntary minimum,
            // depending on pricing_mode. Zero until the parish sets it: nothing here
            // assumes an offering amount.
            $table->unsignedBigInteger('amount')->default(0);
            $table->string('currency', 3)->default('NGN');

            $table->boolean('requires_approval')->default(false);
            $table->unsignedInteger('flow_order')->default(0);
            $table->boolean('status')->default(StatusDefault::INACTIVE)->index();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('intention_types');
    }
};
