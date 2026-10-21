<?php

use App\Enums\InventoryConditionEnum;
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
        // What a holder owns: a society's canopies and chairs, a harvest's stock
        // of yams, a project's materials. Polymorphic for the same reason as
        // bank_accounts - any holder that keeps things can keep a list, and a new
        // one needs no migration.
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();

            $table->morphs('owner');

            $table->string('name', 190);
            $table->decimal('quantity', 12, 2)->default(1);
            $table->string('unit', 30)->nullable(); // pieces, bags, cartons

            // What one unit is worth, in kobo, where anybody knows. Optional:
            // most of a society's things have never been valued.
            $table->unsignedBigInteger('unit_value')->nullable();

            $table->string('item_condition', 20)->default(InventoryConditionEnum::GOOD);
            $table->string('location', 190)->nullable();
            $table->string('custodian', 190)->nullable();
            $table->date('acquired_on')->nullable();
            $table->string('note')->nullable();

            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_items');
    }
};
