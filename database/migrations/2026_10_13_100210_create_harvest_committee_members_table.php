<?php

use App\Enums\HarvestCommitteeRoleEnum;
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
        // One seat on one year's harvest committee. The person is an account, so
        // their name is read from the register rather than typed again here; the
        // committee is set up by whoever holds harvest access, each year afresh.
        Schema::create('harvest_committee_members', function (Blueprint $table) {
            $table->id();

            $table->foreignId('harvest_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('committee_role', 30)->default(HarvestCommitteeRoleEnum::MEMBER);
            $table->unsignedInteger('flow_order')->default(0);
            $table->boolean('status')->default(StatusDefault::ACTIVE)->index();

            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['harvest_year_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('harvest_committee_members');
    }
};
