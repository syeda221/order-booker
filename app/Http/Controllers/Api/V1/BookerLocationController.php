<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\BookerLocationUpdated;
use App\Http\Controllers\Controller;
use App\Models\BookerLocationLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class BookerLocationController extends Controller
{
    /**
     * Save single or batched GPS pings from the Flutter background service.
     * Supports FRD GP-03 (lat, lng, accuracy, speed, heading, battery, is_mock, device_time),
     * GP-05 (idempotent client_uuid), SE-02 (mock flag), SE-03 (>50m accuracy / >150km/h jump).
     */
    public function ping(Request $request): JsonResponse
    {
        $user = $request->user();
        $distributor = BookerAuthController::resolveDistributor($user);

        if (! $distributor) {
            return response()->json([
                'success' => false,
                'message' => 'No active distributor linked to this account.',
            ], 403);
        }

        // Batch mode (offline auto-sync)
        if ($request->has('pings')) {
            $data = $request->validate([
                'pings' => ['required', 'array', 'min:1', 'max:200'],
                'pings.*.client_uuid' => ['nullable', 'string', 'max:64'],
                'pings.*.latitude' => ['required', 'numeric', 'between:-90,90'],
                'pings.*.longitude' => ['required', 'numeric', 'between:-180,180'],
                'pings.*.accuracy' => ['nullable', 'numeric', 'min:0'],
                'pings.*.speed' => ['nullable', 'numeric', 'min:0'],
                'pings.*.heading' => ['nullable', 'numeric', 'between:0,360'],
                'pings.*.battery' => ['nullable', 'integer', 'between:0,100'],
                'pings.*.is_charging' => ['nullable', 'boolean'],
                'pings.*.is_mock' => ['nullable', 'boolean'],
                'pings.*.device_time' => ['nullable', 'date'],
                'pings.*.recorded_at' => ['nullable', 'date'],
            ]);

            $saved = 0;
            $skipped = 0;
            $rejected = 0;

            foreach ($data['pings'] as $p) {
                $result = $this->storePoint($distributor->id, $user->id, $p);
                if ($result === 'duplicate') {
                    $skipped++;
                } elseif ($result === 'rejected') {
                    $rejected++;
                    $saved++;
                } else {
                    $saved++;
                }
            }

            return response()->json([
                'success' => true,
                'saved' => $saved,
                'duplicates_skipped' => $skipped,
                'flagged_rejected' => $rejected,
            ], 201);
        }

        // Single ping mode
        $data = $request->validate([
            'client_uuid' => ['nullable', 'string', 'max:64'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'speed' => ['nullable', 'numeric', 'min:0'],
            'heading' => ['nullable', 'numeric', 'between:0,360'],
            'battery' => ['nullable', 'integer', 'between:0,100'],
            'is_charging' => ['nullable', 'boolean'],
            'is_mock' => ['nullable', 'boolean'],
            'device_time' => ['nullable', 'date'],
            'recorded_at' => ['nullable', 'date'],
        ]);

        $status = $this->storePoint($distributor->id, $user->id, $data);

        return response()->json([
            'success' => true,
            'status' => $status,
        ], 201);
    }

    /**
     * Get live/latest GPS pings for the distributor's bookers (for dashboard/map).
     */
    public function live(Request $request): JsonResponse
    {
        $user = $request->user();
        $distributor = BookerAuthController::resolveDistributor($user);

        if (! $distributor) {
            return response()->json([
                'success' => false,
                'message' => 'No active distributor linked to this account.',
            ], 403);
        }

        $date = $request->query('date', now()->toDateString());

        $query = BookerLocationLog::with('booker:id,name,email')
            ->where('distributor_id', $distributor->id)
            ->whereDate('recorded_at', $date)
            ->where('is_rejected', false)
            ->latest('recorded_at');

        if ($bookerId = $request->query('booker_user_id')) {
            $query->where('booker_user_id', $bookerId);
        } elseif ($user->usertype === 'order_booker') {
            $query->where('booker_user_id', $user->id);
        }

        $logs = $query->limit(200)->get();

        return response()->json([
            'success' => true,
            'date' => $date,
            'latest' => $logs->first(),
            'points' => $logs->map(fn (BookerLocationLog $l) => [
                'id' => $l->id,
                'booker_user_id' => $l->booker_user_id,
                'booker_name' => $l->booker?->name,
                'latitude' => $l->latitude,
                'longitude' => $l->longitude,
                'accuracy' => $l->accuracy,
                'speed' => $l->speed,
                'heading' => $l->heading,
                'battery' => $l->battery,
                'is_charging' => $l->is_charging,
                'is_mock' => $l->is_mock,
                'recorded_at' => optional($l->recorded_at)->toIso8601String(),
                'device_time' => optional($l->device_time)->toIso8601String(),
            ])->values(),
        ]);
    }

    private function storePoint(int $distributorId, int $bookerUserId, array $p): string
    {
        $uuid = $p['client_uuid'] ?? null;
        if ($uuid && BookerLocationLog::where('client_uuid', $uuid)->exists()) {
            return 'duplicate';
        }

        $recordedAt = isset($p['recorded_at']) ? Carbon::parse($p['recorded_at']) : now();
        $deviceTime = isset($p['device_time']) ? Carbon::parse($p['device_time']) : $recordedAt;
        $isMock = (bool) ($p['is_mock'] ?? false);
        $accuracy = isset($p['accuracy']) ? (float) $p['accuracy'] : null;

        $isRejected = false;
        $rejectReason = null;

        if ($isMock) {
            $isRejected = true;
            $rejectReason = 'mock_location';
        } elseif ($accuracy !== null && $accuracy > 50.0) {
            $isRejected = true;
            $rejectReason = 'accuracy_gt_50m';
        } else {
            // Check speed jump > 150 km/h against previous valid point
            $prev = BookerLocationLog::where('booker_user_id', $bookerUserId)
                ->where('is_rejected', false)
                ->where('recorded_at', '<', $recordedAt)
                ->latest('recorded_at')
                ->first();

            if ($prev) {
                $seconds = max(1, $prev->recorded_at->diffInSeconds($recordedAt));
                $meters = $this->haversineMeters(
                    (float) $prev->latitude,
                    (float) $prev->longitude,
                    (float) $p['latitude'],
                    (float) $p['longitude']
                );
                $kmh = ($meters / 1000.0) / ($seconds / 3600.0);
                if ($kmh > 150.0) {
                    $isRejected = true;
                    $rejectReason = 'speed_jump_gt_150kmh';
                }
            }
        }

        $log = BookerLocationLog::create([
            'distributor_id' => $distributorId,
            'booker_user_id' => $bookerUserId,
            'client_uuid' => $uuid,
            'latitude' => $p['latitude'],
            'longitude' => $p['longitude'],
            'accuracy' => $accuracy,
            'speed' => $p['speed'] ?? null,
            'heading' => $p['heading'] ?? null,
            'battery' => $p['battery'] ?? null,
            'is_charging' => (bool) ($p['is_charging'] ?? false),
            'is_mock' => $isMock,
            'is_rejected' => $isRejected,
            'reject_reason' => $rejectReason,
            'recorded_at' => $recordedAt,
            'device_time' => $deviceTime,
        ]);

        if (! $isRejected) {
            try {
                broadcast(new BookerLocationUpdated($log))->toOthers();
            } catch (\Throwable $e) {
                // Safe no-op when broadcasting driver is log/null or Reverb is not running (e.g. shared cPanel)
            }
        }

        return $isRejected ? 'rejected' : 'saved';
    }

    private function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);
        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
