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
        // A society's private roster. Never rendered on a public page.
        Schema::create('society_members', function (Blueprint $table) {
            $table->id();

            $table->foreignId('society_id')->constrained()->cascadeOnDelete();

            // Optional: most members are added by an officer and never sign in.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->string('full_name', 190);
            $table->string('phone', 40)->nullable();
            $table->string('email', 190)->nullable();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->date('joined_on')->nullable();
            $table->boolean('status')->default(StatusDefault::ACTIVE)->index();

            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['society_id', 'full_name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('society_members');
    }
};
