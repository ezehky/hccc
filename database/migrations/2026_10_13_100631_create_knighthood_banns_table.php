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
        // Candidates for investiture into a Catholic knighthood, published before
        // the investiture so that anybody who knows a reason against it can tell
        // the parish priest - the same discipline as a marriage bann, and shown on
        // the same public page. Names, the order and the parish only.
        Schema::create('knighthood_banns', function (Blueprint $table) {
            $table->id();

            $table->string('slug')->unique();

            // The candidate's account where they have one; the name is then read
            // from it. Otherwise the name is typed.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('candidate_name', 190)->nullable();
            $table->string('candidate_parish', 190)->nullable();

            // The order - Knights of St. Mulumba, of St. John, Ladies' auxiliaries
            // - is one of the parish's societies.
            $table->foreignId('society_id')->nullable()->constrained()->nullOnDelete();
            $table->string('knighthood_rank', 120)->nullable(); // Knight, Lady, Knight Commander

            $table->date('investiture_on')->nullable();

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
        Schema::dropIfExists('knighthood_banns');
    }
};
