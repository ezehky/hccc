<?php

use App\Enums\SocietyOfficerEnum;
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
        // One term of one office. A change of executive ends the old rows and
        // starts new ones rather than editing them, so the society keeps a record
        // of who led it and when - and a past president can still hand over.
        Schema::create('society_officers', function (Blueprint $table) {
            $table->id();

            $table->foreignId('society_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('officer_role', 30)->default(SocietyOfficerEnum::SECRETARY);

            $table->date('starts_on');

            // Null is a term still running. A term ending today is still current
            // today; see SocietyOfficer::current().
            $table->date('ends_on')->nullable();

            // Whether this officer may read the roster's contact details and add
            // members. The president and the secretary always may; anybody else
            // only once the president has said so.
            $table->boolean('can_manage_members')->default(false);

            $table->foreignId('appointed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['society_id', 'ends_on']);
            $table->index(['user_id', 'ends_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('society_officers');
    }
};
