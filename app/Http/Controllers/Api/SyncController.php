<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SyncVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lightweight, single-query change-detection endpoint for cross-device and cross-tab live sync.
 * Clients compare compact domain stamps and only refresh modules whose data actually changed.
 */
class SyncController extends Controller
{
    public function state(Request $request, SyncVersionService $syncVersions): JsonResponse
    {
        $state = $syncVersions->stateForUser($request->user());

        return response()->json([
            'versions' => $state['versions'],
            'unread_notifications_count' => $state['unread_notifications_count'],
            'server_time' => now()->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }
}
