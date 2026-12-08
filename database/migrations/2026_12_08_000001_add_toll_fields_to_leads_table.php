<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->decimal('toll_amount', 12, 2)->default(0)->after('base_amount');
            $table->json('tolls')->nullable()->after('toll_amount');
            $table->decimal('route_distance_km', 10, 2)->nullable()->after('tolls');
        });
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $table) => $table->dropColumn(['toll_amount', 'tolls', 'route_distance_km']));
    }
};
