<?php

use App\Enums\ClergyGroupEnum;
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
        Schema::create('clergy', function (Blueprint $table) {
            $table->id();

            // The priest's own account, where he has one. His name, form of address
            // and photograph are then read from it, so the parish never keeps a
            // second copy. A priest of the parish's past usually has no account,
            // and is entered by name instead.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->string('full_name', 190)->nullable();
            $table->string('title', 60)->nullable(); // Rev. Fr., Most Rev.
            $table->string('position', 120)->nullable(); // Parish Priest, Archbishop of the archdiocese
            $table->string('clergy_group', 20)->default(ClergyGroupEnum::CURRENT)->index();
            $table->text('bio')->nullable();
            $table->string('image')->nullable();

            // Free text on purpose: a tenure known only to the year is entered as the
            // year, never padded out to an invented day.
            $table->string('tenure_start', 20)->nullable();
            $table->string('tenure_end', 20)->nullable();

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
        Schema::dropIfExists('clergy');
    }
};
