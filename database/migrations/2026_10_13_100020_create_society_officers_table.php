<?php

use App\Enums\SocietyOfficerEnum;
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
        // The scoped assignment that turns an ordinary member account into a society
        // officer. This is the only thing that grants society access - a society
        // picked on somebody's own profile grants nothing.
        Schema::create('society_officers', function (Blueprint $table) {
            $table->id();

            $table->foreignId('society_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('officer_role', 20)->default(SocietyOfficerEnum::SECRETARY);
            $table->boolean('status')->default(StatusDefault::ACTIVE)->index();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            // One office per person per society. A person may still hold offices in
            // several societies, which is why the key is the pair.
            $table->unique(['society_id', 'user_id']);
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
