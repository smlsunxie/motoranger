<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 零件分類(舊站的 tag,如 輪胎 / 機油),供「挑選維修項目」依分類展開
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->json('tags')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropColumn('tags');
        });
    }
};
