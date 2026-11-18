<?php

use App\Enums\StatusRegistration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * People asking to join the parish from the public form. Nothing here is an
 * account: approving one makes the account through MemberService, puts the
 * person on their church's roll, and keeps the row as the record of who
 * approved it. Rejecting deletes the row.
 *
 * The phone is stored the way users.phone_* is, so a duplicate is found
 * however it was typed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parish_registrations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email', 190)->nullable()->unique();
            $table->string('phone_number', 20)->nullable();
            $table->string('phone_dial_code', 8)->nullable();
            $table->string('phone_iso2', 4)->nullable();
            $table->foreignId('outstation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('address')->nullable();
            $table->string('note', 500)->nullable();
            $table->tinyInteger('registration_status')->default(StatusRegistration::PENDING)->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->unique(['phone_dial_code', 'phone_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parish_registrations');
    }
};
