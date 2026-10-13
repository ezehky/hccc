<?php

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
        Schema::create('office_closures', function (Blueprint $table) {
            $table->id();

            // Null closes every service that day; otherwise only the one named.
            $table->foreignId('office_service_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('closed_on')->index();
            $table->string('note')->nullable();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('office_closures');
    }
};
