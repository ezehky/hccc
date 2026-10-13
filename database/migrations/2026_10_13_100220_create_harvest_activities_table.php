<?php

use App\Enums\HarvestStageEnum;
use App\Enums\StatusActivity;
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
        Schema::create('harvest_activities', function (Blueprint $table) {
            $table->id();

            $table->foreignId('harvest_year_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug');

            // Nullable, and independent of order: a committee milestone may have no fixed
            // day yet, and one Sunday may carry several activities.
            $table->date('activity_date')->nullable()->index();
            $table->string('start_time', 5)->nullable();
            $table->string('harvest_stage', 20)->default(HarvestStageEnum::PROGRAMME);
            $table->unsignedInteger('flow_order')->default(0);

            $table->string('location')->nullable();
            $table->text('description')->nullable();
            $table->foreignId('society_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();

            // Media from the kit's own libraries, never a re-upload per module.
            $table->foreignId('image_folder_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('video_id')->nullable()->constrained()->nullOnDelete();

            $table->tinyInteger('activity_status')->default(StatusActivity::SCHEDULED)->index();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['harvest_year_id', 'slug']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('harvest_activities');
    }
};
