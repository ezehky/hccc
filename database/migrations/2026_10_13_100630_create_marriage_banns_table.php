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
        Schema::create('marriage_banns', function (Blueprint $table) {
            $table->id();

            $table->string('slug')->unique();

            // Approved public fields only. No address, phone number or identity document
            // has a column here, so none can leak onto the page.
            $table->string('groom_name', 190);
            $table->string('groom_parish', 190)->nullable();
            $table->string('bride_name', 190);
            $table->string('bride_parish', 190)->nullable();

            $table->date('publish_from')->index();
            $table->date('publish_until')->index();
            $table->unsignedTinyInteger('rounds')->default(3);

            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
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
        Schema::dropIfExists('marriage_banns');
    }
};
