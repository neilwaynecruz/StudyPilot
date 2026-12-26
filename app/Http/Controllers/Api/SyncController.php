<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SyncVersionService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lightweight, single-query change-detection endpoint for cross-device and cross-tab live sync.
 * Uses HTTP ETag / 304 Not Modified so unchanged polls return 0 bytes over the wire.
 */
class SyncController extends Controller
{
    public function state(Request $request, SyncVersionService $syncVersions): Response
    {
        $state = $syncVersions->stateForUser($request->user());
        $etag = $state['etag'];

        $ifNoneMatch = trim((string) $request->header('If-None-Match', ''));
        if ($ifNoneMatch !== '' && ($ifNoneMatch === $etag || $ifNoneMatch === str_replace('W/', '', $etag))) {
            return response('', 304)
                ->header('ETag', $etag)
                ->header('Cache-Control', 'no-cache, private');
        }

        return response()->json([
            'versions' => $state['versions'],
            'unread_notifications_count' => $state['unread_notifications_count'],
            'server_time' => now()->toIso8601String(),
        ])
            ->header('ETag', $etag)
            ->header('Cache-Control', 'no-cache, private');
    }
}
