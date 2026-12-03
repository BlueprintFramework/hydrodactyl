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
        Schema::table('locations', function (Blueprint $table) {
            $table->char('region_flag', 2)->nullable()->after('long')->comment('ISO 3166-1 alpha-2 country code used to render the region flag');
            $table->string('region_name', 191)->nullable()->after('region_flag')->comment('State or Town the region is located in');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropColumn(['region_flag', 'region_name']);
        });
    }
};
