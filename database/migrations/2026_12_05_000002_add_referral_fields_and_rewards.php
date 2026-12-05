<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('referral_code', 9)->nullable()->unique()->after('email');
            $table->foreignId('referred_by')->nullable()->after('referral_code')->constrained('users')->nullOnDelete();
            $table->decimal('wallet_balance', 12, 2)->default(0)->after('referred_by');
        });

        Schema::create('referral_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('referred_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('subscription_id')->unique()->constrained('subscriptions')->cascadeOnDelete();
            $table->unsignedTinyInteger('reward_sequence');
            $table->decimal('subscription_amount', 12, 2);
            $table->decimal('reward_percentage', 5, 2);
            $table->decimal('reward_amount', 12, 2);
            $table->string('status', 20)->default('credited');
            $table->timestamp('credited_at')->nullable();
            $table->timestamps();
            $table->index(['referrer_id', 'created_at']);
            $table->unique(['referred_user_id', 'reward_sequence']);
        });

        User::query()->whereNull('referral_code')->orderBy('id')->each(function (User $user) {
            do {
                $code = 'TRANS' . random_int(10000, 99999);
            } while (DB::table('users')->where('referral_code', $code)->exists());
            DB::table('users')->where('id', $user->id)->update(['referral_code' => $code]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_rewards');
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['referred_by']);
            $table->dropUnique(['referral_code']);
            $table->dropColumn(['referral_code', 'referred_by', 'wallet_balance']);
        });
    }
};
