<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * RN-10: an open offer (pending or counteroffer) expires 3 days after it was made, or after the counteroffer.
     * The counteroffer restarts the count, so created_at isn't enough: the date is stored.
     */
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            // Indexed: the hourly job (offers:expire) looks for the ones that are past it
            $table->timestamp('expires_at')->nullable()->index()->after('counteroffer_made');
        });

        // Offers already open: 3 days from when they were made
        DB::table('offers')
            ->whereIn('offer_status_id', DB::table('offer_statuses')->whereIn('code', ['pending', 'counteroffer'])->select('id'))
            ->update(['expires_at' => DB::raw("created_at + interval '3 days'")]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropIndex(['expires_at']);
            $table->dropColumn('expires_at');
        });
    }
};
