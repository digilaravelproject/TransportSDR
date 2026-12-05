<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{ReferralReward, User};
use Illuminate\Http\Request;

class ReferralController extends Controller
{
    public function userByCode(string $code)
    {
        $user = User::where('referral_code', strtoupper($code))->first();
        if (!$user) return response()->json(['success' => false, 'message' => 'Referral code not found.'], 404);

        return response()->json(['success' => true, 'data' => [
            'id' => $user->id, 'name' => $user->name, 'referral_code' => $user->referral_code,
        ]]);
    }

    public function wallet(Request $request)
    {
        $user = $request->user();
        $rewards = ReferralReward::where('referrer_id', $user->id)
            ->with(['referredUser:id,name,email', 'subscription:id,plan_id,total_amount'])
            ->latest()->paginate(min((int) $request->input('per_page', 20), 100));

        return response()->json([
            'success' => true,
            'data' => [
                'balance' => (float) $user->wallet_balance,
                'currency' => 'INR',
                'total_referral_earnings' => (float) ReferralReward::where('referrer_id', $user->id)->where('status', 'credited')->sum('reward_amount'),
                'history' => $rewards->items(),
            ],
            'meta' => ['total' => $rewards->total(), 'current_page' => $rewards->currentPage(), 'last_page' => $rewards->lastPage()],
        ]);
    }
}
