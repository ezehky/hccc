<?php

use App\Enums\StatusMembership;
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
        // A person's place in one society. The person is always an account -
        // name, phone and zone live on users once, however many societies they
        // belong to - so there are no copies here to drift apart.
        Schema::create('society_members', function (Blueprint $table) {
            $table->id();

            $table->foreignId('society_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->tinyInteger('membership_status')->default(StatusMembership::ACTIVE)->index();

            // Where a member who is no longer one went - CYON to CMO or CWO.
            $table->foreignId('moved_to_society_id')->nullable()->constrained('societies')->nullOnDelete();

            $table->date('joined_on')->nullable();
            $table->date('left_on')->nullable();
            $table->string('status_note')->nullable();

            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['society_id', 'user_id']);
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
