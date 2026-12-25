<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BookerVisit;
use App\Models\DistributorCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookerVisitController extends Controller
{
    public function index(Request $request): JsonResponse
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

        $query = BookerVisit::with(['customer:id,shop_name,area,phone', 'booking:id,booking_no,grand_total,status'])
            ->where('distributor_id', $distributor->id)
            ->whereDate('visit_date', $date)
            ->latest('visited_at');

        if ($user->usertype === 'order_booker') {
            $query->where('booker_user_id', $user->id);
        }

        if ($type = $request->query('visit_type')) {
            if (in_array($type, ['check_in', 'ordered', 'no_order'], true)) {
                $query->where('visit_type', $type);
            }
        }

        $visits = $query->get();

        return response()->json([
            'success' => true,
            'date' => $date,
            'summary' => [
                'total_visits' => $visits->count(),
                'ordered_visits' => $visits->where('visit_type', 'ordered')->count(),
                'no_order_visits' => $visits->where('visit_type', 'no_order')->count(),
                'check_ins' => $visits->where('visit_type', 'check_in')->count(),
            ],
            'visits' => $visits->map(fn (BookerVisit $v) => [
                'id' => $v->id,
                'customer_id' => $v->distributor_customer_id,
                'shop_name' => $v->customer?->shop_name,
                'area' => $v->customer?->area,
                'visit_type' => $v->visit_type,
                'no_order_reason' => $v->no_order_reason,
                'notes' => $v->notes,
                'latitude' => $v->latitude,
                'longitude' => $v->longitude,
                'booking_no' => $v->booking?->booking_no,
                'visited_at' => optional($v->visited_at)->toIso8601String(),
            ])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $distributor = BookerAuthController::resolveDistributor($user);

        if (! $distributor) {
            return response()->json([
                'success' => false,
                'message' => 'No active distributor linked to this account.',
            ], 403);
        }

        $data = $request->validate([
            'distributor_customer_id' => ['required', 'integer', 'exists:distributor_customers,id'],
            'visit_type' => ['required', 'in:check_in,no_order'],
            'no_order_reason' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        if ($data['visit_type'] === 'no_order' && empty($data['no_order_reason'])) {
            return response()->json([
                'success' => false,
                'message' => 'Please select a reason for the no-order visit.',
            ], 422);
        }

        $customer = DistributorCustomer::where('distributor_id', $distributor->id)
            ->findOrFail($data['distributor_customer_id']);

        $visit = BookerVisit::create([
            'distributor_id' => $distributor->id,
            'booker_user_id' => $user->id,
            'distributor_customer_id' => $customer->id,
            'visit_date' => now()->toDateString(),
            'visit_type' => $data['visit_type'],
            'no_order_reason' => $data['no_order_reason'] ?? null,
            'notes' => $data['notes'] ?? null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'visited_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => $data['visit_type'] === 'no_order'
                ? "No-order visit logged for {$customer->shop_name}."
                : "Checked in at {$customer->shop_name}.",
            'visit' => [
                'id' => $visit->id,
                'shop_name' => $customer->shop_name,
                'visit_type' => $visit->visit_type,
                'no_order_reason' => $visit->no_order_reason,
                'latitude' => $visit->latitude,
                'longitude' => $visit->longitude,
                'visited_at' => optional($visit->visited_at)->toIso8601String(),
            ],
        ], 201);
    }
}
