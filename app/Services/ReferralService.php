<?php

namespace App\Services;

use App\Models\{ReferralReward, Subscription, User};
use Illuminate\Support\Facades\DB;

class ReferralService
{
    public function generateUniqueCode(): string
    {
        do {
            $code = 'TRANS' . random_int(10000, 99999);
        } while (User::where('referral_code', $code)->exists());

        return $code;
    }

    public function resolveReferrer(?string $code): ?User
    {
        return $code ? User::where('referral_code', strtoupper(trim($code)))->first() : null;
    }

    public function creditForSubscription(Subscription $subscription): ?ReferralReward
    {
        return DB::transaction(function () use ($subscription) {
            if (ReferralReward::where('subscription_id', $subscription->id)->exists()) {
                return ReferralReward::where('subscription_id', $subscription->id)->first();
            }

            $buyer = User::lockForUpdate()->find($subscription->user_id);
            if (!$buyer?->referred_by) {
                return null;
            }

            $sequence = ReferralReward::where('referred_user_id', $buyer->id)->lockForUpdate()->count() + 1;
            $percentage = match ($sequence) {
                1 => 50,
                2, 3 => 25,
                default => 0,
            };
            if ($percentage === 0) {
                return null;
            }

            $referrer = User::lockForUpdate()->find($buyer->referred_by);
            if (!$referrer) {
                return null;
            }

            $paidAmount = (float) ($subscription->total_amount ?: $subscription->amount);
            $rewardAmount = round($paidAmount * $percentage / 100, 2);
            $reward = ReferralReward::create([
                'referrer_id' => $referrer->id,
                'referred_user_id' => $buyer->id,
                'subscription_id' => $subscription->id,
                'reward_sequence' => $sequence,
                'subscription_amount' => $paidAmount,
                'reward_percentage' => $percentage,
                'reward_amount' => $rewardAmount,
                'credited_at' => now(),
            ]);

            $referrer->increment('wallet_balance', $rewardAmount);
            DB::table('cash_book_entries')->insert([
                'tenant_id' => $referrer->tenant_id,
                'entry_type' => 'income',
                'payment_mode' => 'wallet',
                'category' => 'referral_bonus',
                'amount' => $rewardAmount,
                'description' => "Referral bonus #{$sequence} from {$buyer->name}'s subscription",
                'entry_date' => now()->toDateString(),
                'reference_number' => 'REF-' . $reward->id,
                'created_by' => $referrer->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $reward;
        });
    }
}
