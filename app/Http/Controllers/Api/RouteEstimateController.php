<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\RouteEstimateService;
use Illuminate\Http\Request;

class RouteEstimateController extends Controller
{
    public function __invoke(Request $request, RouteEstimateService $service)
    {
        $data = $request->validate([
            'points' => 'required|array|min:2|max:25',
            'points.*.name' => 'nullable|string|max:255',
            'points.*.lat' => 'required|numeric|between:-90,90',
            'points.*.lng' => 'required|numeric|between:-180,180',
        ]);

        try {
            return response()->json(['success' => true, 'data' => $service->estimate($data['points'])]);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['success' => false, 'message' => 'The free routing service is temporarily unavailable.'], 503);
        }
    }
}
