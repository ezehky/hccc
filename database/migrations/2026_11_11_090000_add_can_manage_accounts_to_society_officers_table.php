<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether this officer may add, change or remove the society's bank accounts.
 * The president always may; anybody else only once the president has said so.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('society_officers', function (Blueprint $table) {
            $table->boolean('can_manage_accounts')->default(false)->after('can_manage_members');
        });
    }

    public function down(): void
    {
        Schema::table('society_officers', function (Blueprint $table) {
            $table->dropColumn('can_manage_accounts');
        });
    }
};
