<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** 'zz' is not an ISO 639-1 code: it is for books in any language that is not in the list. */
    private const LANGUAGES = [
        'ar' => 'Árabe',
        'zh' => 'Chino',
        'ko' => 'Coreano',
        'ja' => 'Japonés',
        'nl' => 'Neerlandés',
        'pl' => 'Polaco',
        'ro' => 'Rumano',
        'ru' => 'Ruso',
        'uk' => 'Ucraniano',
        'zz' => 'Otro idioma',
    ];

    /**
     * In a migration and not in LanguageSeeder, so they reach production when it is deployed.
     */
    public function up(): void
    {
        foreach (self::LANGUAGES as $code => $name) {
            DB::table('languages')->insertOrIgnore([
                'code' => $code,
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations. It fails if a book already uses one of them.
     */
    public function down(): void
    {
        DB::table('languages')->whereIn('code', array_keys(self::LANGUAGES))->delete();
    }
};
