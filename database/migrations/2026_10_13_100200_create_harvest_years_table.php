<?php

use App\Enums\HarvestStageEnum;
use App\Enums\StatusDefault;
use App\Enums\StatusYes;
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
        Schema::create('harvest_years', function (Blueprint $table) {
            $table->id();

            $table->unsignedSmallInteger('year')->unique();
            $table->string('theme')->nullable();
            $table->text('intro')->nullable();
            $table->string('image')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('harvest_stage', 20)->default(HarvestStageEnum::PLANNING);

            // Chosen by an administrator. HarvestService keeps it to one row at a time;
            // the current year is never guessed from the calendar.
            $table->tinyInteger('is_current')->default(StatusYes::NO)->index();

            $table->text('levy_guidance')->nullable();

            // Aggregate verified totals on the public page. Off until somebody decides
            // the parish wants them shown.
            $table->boolean('show_progress')->default(false);
            $table->boolean('allow_late_settlement')->default(false);

            $table->foreignId('image_folder_id')->nullable()->constrained()->nullOnDelete();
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
        Schema::dropIfExists('harvest_years');
    }
};
