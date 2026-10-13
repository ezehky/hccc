<?php

use App\Enums\ProjectStageEnum;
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
        Schema::create('projects', function (Blueprint $table) {
            $table->id();

            $table->string('title');
            $table->string('slug')->unique();
            $table->string('summary')->nullable();
            $table->text('content')->nullable();
            $table->string('image')->nullable();
            $table->string('project_stage', 20)->default(ProjectStageEnum::PLANNED)->index();

            // Optional. A project without a published target shows no progress bar
            // rather than an invented one.
            $table->unsignedBigInteger('target_amount')->nullable();
            $table->string('currency', 3)->default('NGN');

            $table->boolean('accepts_donations')->default(false);
            $table->boolean('show_progress')->default(false);

            $table->foreignId('image_folder_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('video_id')->nullable()->constrained()->nullOnDelete();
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
        Schema::dropIfExists('projects');
    }
};
