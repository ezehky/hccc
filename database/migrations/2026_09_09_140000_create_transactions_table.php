<?php

use App\Enums\StatusTransaction;
use App\Enums\TransactionTypeEnum;
use App\Enums\TransactionViaEnum;
use App\Enums\TransactionWalletEnum;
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
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();

            // Nullable, and never cascaded: a parish receipt outlives the account
            // that paid it, and a walk-in payment at the catechist office belongs
            // to nobody with an account at all. payer_* carries who paid either way.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('payer_name', 190)->nullable();
            $table->string('payer_email', 190)->nullable();
            $table->string('payer_phone', 40)->nullable();

            // The public identifier, from kReferenceId(). Route binding uses it so
            // a receipt URL never leaks how many transactions the platform has
            // processed, and support can read one down a phone line.
            $table->string('reference', 200)->unique();

            $table->string('transaction_type', 20)->default(TransactionTypeEnum::CREDIT)->index();
            $table->string('transaction_group', 100)->index(); // TransactionGroupEnum
            $table->string('transaction_wallet', 50)->default(TransactionWalletEnum::BALANCE)->index();

            // Minor units, read through MoneyCast. A raw sum() over this column is
            // in kobo/cents and has to be divided before it is shown to anybody.
            $table->unsignedBigInteger('amount');

            $table->string('description');
            $table->string('via', 50)->default(TransactionViaEnum::PLATFORM)->index();

            // Whatever the money was against — a Mass booking, a harvest levy, a
            // project. Nullable because a deposit is against nothing but itself.
            $table->nullableMorphs('transactionable');

            $table->tinyInteger('status')->default(StatusTransaction::CONFIRMED)->index();

            // Stored on every row so totals are never summed across currencies.
            $table->string('currency', 3)->default('NGN');

            // When the money actually reached the parish, which reports filter on
            // — distinct from created_at, the moment somebody typed it in.
            $table->timestamp('received_at')->nullable()->index();

            // Staff who keyed a manual payment in, and staff who confirmed the
            // money was really there. Both null for a payment made on the site and
            // verified by the gateway.
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();

            // A teller slip, POS or bank reference quoted by a manual entry. Indexed
            // so the same deposit cannot quietly be entered twice.
            $table->string('external_reference', 190)->nullable()->index();

            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            // Every statement, receipt list and export is one user's rows in date
            // order; the admin queue is the same query without the user.
            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
