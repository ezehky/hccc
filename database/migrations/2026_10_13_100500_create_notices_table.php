<?php

use App\Enums\StatusNotice;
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
        // Parish announcements. Distinct from the kit's announcements table, which is
        // the single popup on the public site.
        Schema::create('notices', function (Blueprint $table) {
            $table->id();

            // Null for a parish-wide notice; set when a society officer submitted it.
            $table->foreignId('society_id')->nullable()->constrained()->nullOnDelete();

            // An edit to a live notice is a new row pointing at the original, reviewed
            // on its own. The live wording stays up until the revision is approved.
            $table->foreignId('revision_of')->nullable()->constrained('notices')->nullOnDelete();

            $table->string('title');
            $table->string('slug')->index();
            $table->string('excerpt')->nullable();
            $table->text('body');
            $table->string('image')->nullable();

            $table->boolean('is_pinned')->default(false)->index();
            $table->timestamp('publish_at')->nullable()->index();
            $table->timestamp('expires_at')->nullable();

            $table->tinyInteger('status')->default(StatusNotice::DRAFT)->index();

            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note')->nullable();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notices');
    }
};
