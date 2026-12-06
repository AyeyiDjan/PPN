<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('circles', function (Blueprint $table) {
            $table->dropColumn('icon');
        });

        Schema::table('tags', function (Blueprint $table) {
            $table->string('color', 20)->default('#072F1F')->after('slug');
        });

        DB::table('tags')->select(['id', 'style'])->orderBy('id')->chunkById(100, function ($rows): void {
            foreach ($rows as $row) {
                $hex = match ($row->style) {
                    'success' => '#22C55E',
                    'pending' => '#F97316',
                    'forest' => '#072F1F',
                    default => '#6C7E75',
                };

                DB::table('tags')->where('id', $row->id)->update(['color' => $hex]);
            }
        });

        Schema::table('tags', function (Blueprint $table) {
            $table->dropColumn('style');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('circles', function (Blueprint $table) {
            $table->string('icon', 60)->default('bi-people-fill')->after('color');
        });

        Schema::table('tags', function (Blueprint $table) {
            $table->string('style', 30)->default('default')->after('slug');
        });

        Schema::table('tags', function (Blueprint $table) {
            $table->dropColumn('color');
        });
    }
};
