<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_batches', function (Blueprint $table) {
            $table->unsignedInteger('carryover_bird_count')->default(0)->after('live_bird_count');
            $table->decimal('carryover_weight_kg', 10, 2)->default(0)->after('carryover_bird_count');
            $table->decimal('carryover_cost', 15, 2)->default(0)->after('carryover_weight_kg');
        });
    }

    public function down(): void
    {
        Schema::table('production_batches', function (Blueprint $table) {
            $table->dropColumn(['carryover_bird_count', 'carryover_weight_kg', 'carryover_cost']);
        });
    }
};
