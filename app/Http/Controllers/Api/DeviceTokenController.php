<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use Illuminate\Http\Request;

class DeviceTokenController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string|max:4096',
            'platform' => 'required|in:android,ios,web',
            'device_id' => 'nullable|string|max:255',
        ]);
        $user = $request->user();
        $token = DeviceToken::updateOrCreate(
            ['token' => $data['token']],
            ['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'platform' => $data['platform'],
             'device_id' => $data['device_id'] ?? null, 'is_active' => true, 'last_used_at' => now()]
        );
        return response()->json(['success' => true, 'message' => 'Mobile token saved.', 'data' => $token], 201);
    }

    public function destroy(Request $request)
    {
        $data = $request->validate(['token' => 'required|string|max:4096']);
        DeviceToken::where('user_id', $request->user()->id)->where('token', $data['token'])->update(['is_active' => false]);
        return response()->json(['success' => true, 'message' => 'Mobile token removed.']);
    }
}
