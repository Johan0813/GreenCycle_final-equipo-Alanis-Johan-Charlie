<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trees', function (Blueprint $table) {
            $table->timestamp('boost_until')->nullable();
            $table->timestamp('water_until')->nullable();
            $table->timestamp('next_water_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trees', function (Blueprint $table) {
            $table->dropColumn([
                'boost_until',
                'water_until',
                'next_water_at',
            ]);
        });
    }
};
