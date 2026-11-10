<?php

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
        Schema::table('user_profiles', function (Blueprint $table) {
            // Whether this person appears on the public Find Me page. Off until
            // they turn it on themselves - nobody is listed by default, and
            // nobody but the account holder can list them.
            $table->boolean('directory_listed')->default(false)->index()->after('socials');

            // What the listing shows besides the name, as DirectoryShareEnum
            // values. A list rather than a column each: it is read whole, with
            // the profile, and never queried across accounts.
            $table->json('directory_shares')->nullable()->after('directory_listed');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropColumn(['directory_listed', 'directory_shares']);
        });
    }
};
