<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The username is now chosen by each user and identifies them: "Ane" and "ane" are the same one.
     */
    public function up(): void
    {
        DB::statement('create unique index users_username_lower_unique on users (lower(username))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('drop index users_username_lower_unique');
    }
};
