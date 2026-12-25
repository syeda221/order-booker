<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BookerVisit;
use App\Models\DistributorCustomer;
use App\Models\DistributorShopBooking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookerDashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        $distributor = BookerAuthController::resolveDistributor($user);

        if (! $distributor) {
            return response()->json([
                'success' => false,
                'message' => 'No active distributor linked to this account.',
            ], 403);
        }

        $today = now()->toDateString();

        $bookingsQuery = DistributorShopBooking::where('distributor_id', $distributor->id);
        if ($user->usertype === 'order_booker') {
            $bookingsQuery->where('booker_user_id', $user->id);
        }

        $todayQuery = (clone $bookingsQuery)->whereDate('booking_date', $today);

        $todayBookings = (clone $todayQuery)->where('status', '!=', 'cancelled')->count();
        $todaySales = (float) (clone $todayQuery)->where('status', '!=', 'cancelled')->sum('grand_total');
        $bookedCount = (clone $bookingsQuery)->where('status', 'booked')->count();
        $deliveredCount = (clone $bookingsQuery)->where('status', 'delivered')->count();

        $customersQuery = DistributorCustomer::where('distributor_id', $distributor->id)
            ->where('status', 'active');
        if ($user->usertype === 'order_booker') {
            $customersQuery->where(function ($q) use ($user) {
                $q->where('booker_user_id', $user->id)
                    ->orWhereNull('booker_user_id');
            });
        }

        $recentBookings = (clone $bookingsQuery)
            ->with(['customer:id,shop_name,area'])
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(fn (DistributorShopBooking $b) => [
                'id' => $b->id,
                'booking_no' => $b->booking_no,
                'shop_name' => $b->customer?->shop_name,
                'area' => $b->customer?->area,
                'payment_type' => $b->payment_type ?: 'cash',
                'total_items' => (int) $b->total_items,
                'total_qty' => (float) $b->total_qty,
                'grand_total' => (float) $b->grand_total,
                'status' => $b->status,
                'booking_date' => optional($b->booking_date)->toDateString(),
            ]);

        $visitsQuery = BookerVisit::where('distributor_id', $distributor->id)
            ->whereDate('visit_date', $today);
        if ($user->usertype === 'order_booker') {
            $visitsQuery->where('booker_user_id', $user->id);
        }

        return response()->json([
            'success' => true,
            'date' => $today,
            'today_bookings' => $todayBookings,
            'today_sales' => $todaySales,
            'today_visits' => (clone $visitsQuery)->count(),
            'no_order_visits' => (clone $visitsQuery)->where('visit_type', 'no_order')->count(),
            'pending_bookings' => $bookedCount,
            'delivered_bookings' => $deliveredCount,
            'assigned_customers' => $customersQuery->count(),
            'recent_bookings' => $recentBookings,
        ]);
    }
}
