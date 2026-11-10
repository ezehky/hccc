<?php

use App\Enums\StatusDefault;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * What people pledge towards when it is not a project or a harvest - a
     * launching, a thanksgiving, "the parish bus". An appeal is a pledge target
     * like a project is: staff record pledges against it, and the public pledge
     * redemption form offers the open ones in its dropdown.
     */
    public function up(): void
    {
        Schema::create('pledge_appeals', function (Blueprint $table) {
            $table->id();

            $table->string('title');
            $table->string('slug')->unique();
            $table->string('summary')->nullable();

            $table->unsignedInteger('flow_order')->default(0);

            // Open appeals are offered for redemption. Closing one keeps its
            // pledges and payments; it only leaves the dropdown.
            $table->boolean('status')->default(StatusDefault::ACTIVE)->index();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pledge_appeals');
    }
};
