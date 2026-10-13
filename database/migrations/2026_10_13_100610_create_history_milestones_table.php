<?php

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
        Schema::create('history_milestones', function (Blueprint $table) {
            $table->id();

            $table->unsignedSmallInteger('year')->index();

            // Optional. Precision is whatever the record supports.
            $table->unsignedTinyInteger('month')->nullable();
            $table->unsignedTinyInteger('day')->nullable();

            $table->string('title');
            $table->text('body')->nullable();
            $table->string('image')->nullable();
            $table->foreignId('image_folder_id')->nullable()->constrained()->nullOnDelete();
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
        Schema::dropIfExists('history_milestones');
    }
};
