<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('token')->unique();
            $table->string('platform', 20)->default('android');
            $table->string('device_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'user_id', 'is_active']);
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->json('delivery')->nullable()->after('priority');
            $table->string('event_key')->nullable()->after('delivery')->index();
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) { $table->dropIndex(['event_key']); $table->dropColumn(['delivery', 'event_key']); });
        Schema::dropIfExists('device_tokens');
    }
};
