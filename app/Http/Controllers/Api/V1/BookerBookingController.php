<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BookerVisit;
use App\Models\DistributorCustomer;
use App\Models\DistributorShopBooking;
use App\Models\DistributorShopBookingItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookerBookingController extends Controller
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

        $query = DistributorShopBooking::with(['customer:id,shop_name,area,phone'])
            ->where('distributor_id', $distributor->id)
            ->latest('id');

        if ($user->usertype === 'order_booker') {
            $query->where('booker_user_id', $user->id);
        }

        if ($status = $request->query('status')) {
            if (in_array($status, ['booked', 'delivered', 'cancelled'], true)) {
                $query->where('status', $status);
            }
        }

        if ($date = $request->query('date')) {
            $query->whereDate('booking_date', $date);
        }

        if ($customerId = $request->query('customer_id')) {
            $query->where('distributor_customer_id', $customerId);
        }

        $bookings = $query->limit(100)->get()->map(fn (DistributorShopBooking $b) => [
            'id' => $b->id,
            'booking_no' => $b->booking_no,
            'customer_id' => $b->distributor_customer_id,
            'shop_name' => $b->customer?->shop_name,
            'area' => $b->customer?->area,
            'booking_date' => optional($b->booking_date)->toDateString(),
            'payment_type' => $b->payment_type ?: 'cash',
            'total_items' => (int) $b->total_items,
            'total_qty' => (float) $b->total_qty,
            'subtotal' => (float) $b->subtotal,
            'discount' => (float) $b->discount,
            'grand_total' => (float) $b->grand_total,
            'status' => $b->status,
            'converted_sale_id' => $b->converted_sale_id,
            'notes' => $b->notes,
        ]);

        return response()->json([
            'success' => true,
            'bookings' => $bookings,
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $distributor = BookerAuthController::resolveDistributor($user);

        if (! $distributor) {
            return response()->json([
                'success' => false,
                'message' => 'No active distributor linked to this account.',
            ], 403);
        }

        $query = DistributorShopBooking::with([
            'customer:id,shop_name,owner_name,phone,area,address,current_balance',
            'items.product:id,item_name,item_code',
            'items.variant:id,variant_name,size_label',
        ])->where('distributor_id', $distributor->id);

        if ($user->usertype === 'order_booker') {
            $query->where('booker_user_id', $user->id);
        }

        $booking = $query->findOrFail($id);

        return response()->json([
            'success' => true,
            'booking' => [
                'id' => $booking->id,
                'booking_no' => $booking->booking_no,
                'booking_date' => optional($booking->booking_date)->toDateString(),
                'payment_type' => $booking->payment_type ?: 'cash',
                'status' => $booking->status,
                'subtotal' => (float) $booking->subtotal,
                'discount' => (float) $booking->discount,
                'grand_total' => (float) $booking->grand_total,
                'total_items' => (int) $booking->total_items,
                'total_qty' => (float) $booking->total_qty,
                'converted_sale_id' => $booking->converted_sale_id,
                'notes' => $booking->notes,
                'customer' => [
                    'id' => $booking->customer?->id,
                    'shop_name' => $booking->customer?->shop_name,
                    'owner_name' => $booking->customer?->owner_name,
                    'phone' => $booking->customer?->phone,
                    'area' => $booking->customer?->area,
                    'current_balance' => (float) ($booking->customer?->current_balance ?? 0),
                ],
                'items' => $booking->items->map(fn (DistributorShopBookingItem $it) => [
                    'id' => $it->id,
                    'product_id' => $it->product_id,
                    'product_name' => $it->product?->item_name,
                    'variant_id' => $it->variant_id,
                    'variant_name' => $it->variant ? ($it->variant->size_label ?: $it->variant->variant_name) : null,
                    'qty' => (float) $it->qty,
                    'trade_offer' => (float) ($it->trade_offer ?? 0),
                    'unit_price' => (float) $it->unit_price,
                    'subtotal' => (float) $it->subtotal,
                ])->values(),
            ],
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
            'payment_type' => ['nullable', 'in:cash,credit'],
            'booking_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.qty' => ['required', 'numeric', 'min:0'],
            'items.*.trade_offer' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $booking = DB::transaction(function () use ($data, $user, $distributor) {
                $customer = DistributorCustomer::where('distributor_id', $distributor->id)
                    ->where('status', 'active')
                    ->findOrFail($data['distributor_customer_id']);

                $subtotal = 0;
                $totalQty = 0;
                $preparedItems = [];

                foreach ($data['items'] as $entry) {
                    $qty = (float) ($entry['qty'] ?? 0);
                    $tradeOffer = max(0, (float) ($entry['trade_offer'] ?? 0));
                    if ($qty <= 0 && $tradeOffer <= 0) {
                        continue;
                    }

                    $product = Product::findOrFail($entry['product_id']);
                    $variantId = $entry['variant_id'] ?? null;

                    if (isset($entry['unit_price']) && (float) $entry['unit_price'] > 0) {
                        $unitPrice = (float) $entry['unit_price'];
                    } elseif ($variantId) {
                        $variant = ProductVariant::where('product_id', $product->id)->findOrFail($variantId);
                        $unitPrice = (float) ($variant->wholesale_price > 0 ? $variant->wholesale_price : $variant->price);
                    } else {
                        $unitPrice = (float) ((float) ($product->wholesale_price ?? 0) > 0 ? $product->wholesale_price : ($product->price ?? 0));
                    }

                    $lineSubtotal = round($qty * $unitPrice, 2);
                    $subtotal += $lineSubtotal;
                    $totalQty += $qty;

                    $preparedItems[] = [
                        'product_id' => $product->id,
                        'variant_id' => $variantId,
                        'qty' => $qty,
                        'trade_offer' => $tradeOffer,
                        'unit_price' => $unitPrice,
                        'subtotal' => $lineSubtotal,
                    ];
                }

                if (empty($preparedItems)) {
                    throw new \RuntimeException('Please add at least one product with quantity to book order.');
                }

                // Exact company-approved discount rule from DistributorPortalController
                $approvedPct = (float) $customer->effective_discount;
                $discount = round(($subtotal * $approvedPct) / 100, 2);
                $grandTotal = max(0, round($subtotal - $discount, 2));

                $booking = DistributorShopBooking::create([
                    'booking_no' => DistributorShopBooking::generateBookingNo(),
                    'distributor_id' => $distributor->id,
                    'booker_user_id' => $user->id,
                    'distributor_customer_id' => $customer->id,
                    'booking_date' => $data['booking_date'] ?? now()->toDateString(),
                    'payment_type' => $data['payment_type'] ?? 'cash',
                    'total_items' => count($preparedItems),
                    'total_qty' => $totalQty,
                    'subtotal' => $subtotal,
                    'discount' => $discount,
                    'grand_total' => $grandTotal,
                    'status' => 'booked',
                    'notes' => $data['notes'] ?? null,
                    'latitude' => $data['latitude'] ?? null,
                    'longitude' => $data['longitude'] ?? null,
                    'gps_captured_at' => (isset($data['latitude'], $data['longitude'])) ? now() : null,
                ]);

                foreach ($preparedItems as $item) {
                    DistributorShopBookingItem::create([
                        'booking_id' => $booking->id,
                        'product_id' => $item['product_id'],
                        'variant_id' => $item['variant_id'],
                        'qty' => $item['qty'],
                        'trade_offer' => $item['trade_offer'],
                        'unit_price' => $item['unit_price'],
                        'subtotal' => $item['subtotal'],
                    ]);
                }

                // Auto-log productive visit with GPS coordinates
                BookerVisit::create([
                    'distributor_id' => $distributor->id,
                    'booker_user_id' => $user->id,
                    'distributor_customer_id' => $customer->id,
                    'visit_date' => $data['booking_date'] ?? now()->toDateString(),
                    'visit_type' => 'ordered',
                    'notes' => 'Booking: ' . $booking->booking_no,
                    'latitude' => $data['latitude'] ?? null,
                    'longitude' => $data['longitude'] ?? null,
                    'booking_id' => $booking->id,
                    'visited_at' => now(),
                ]);

                // NOTE: Stock is NOT deducted and Customer Ledger is NOT debited on booking.
                // Both happen only when Distributor delivers via existing web portal.
                return $booking;
            });

            $booking->load('customer:id,shop_name');

            return response()->json([
                'success' => true,
                'message' => "Booking {$booking->booking_no} created successfully.",
                'booking' => [
                    'id' => $booking->id,
                    'booking_no' => $booking->booking_no,
                    'shop_name' => $booking->customer?->shop_name,
                    'payment_type' => $booking->payment_type,
                    'subtotal' => (float) $booking->subtotal,
                    'discount' => (float) $booking->discount,
                    'grand_total' => (float) $booking->grand_total,
                    'status' => $booking->status,
                    'total_items' => (int) $booking->total_items,
                ],
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $distributor = BookerAuthController::resolveDistributor($user);

        if (! $distributor) {
            return response()->json([
                'success' => false,
                'message' => 'No active distributor linked to this account.',
            ], 403);
        }

        $query = DistributorShopBooking::where('distributor_id', $distributor->id);
        if ($user->usertype === 'order_booker') {
            $query->where('booker_user_id', $user->id);
        }

        $booking = $query->findOrFail($id);

        if ($booking->status !== 'booked') {
            return response()->json([
                'success' => false,
                'message' => 'Only bookings with status "booked" can be edited.',
            ], 422);
        }

        $data = $request->validate([
            'payment_type' => ['nullable', 'in:cash,credit'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.qty' => ['required', 'numeric', 'min:0'],
            'items.*.trade_offer' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            DB::transaction(function () use ($booking, $data) {
                $customer = DistributorCustomer::findOrFail($booking->distributor_customer_id);
                $subtotal = 0;
                $totalQty = 0;
                $preparedItems = [];

                foreach ($data['items'] as $entry) {
                    $qty = (float) ($entry['qty'] ?? 0);
                    $tradeOffer = max(0, (float) ($entry['trade_offer'] ?? 0));
                    if ($qty <= 0 && $tradeOffer <= 0) {
                        continue;
                    }

                    $product = Product::findOrFail($entry['product_id']);
                    $variantId = $entry['variant_id'] ?? null;

                    if (isset($entry['unit_price']) && (float) $entry['unit_price'] > 0) {
                        $unitPrice = (float) $entry['unit_price'];
                    } elseif ($variantId) {
                        $variant = ProductVariant::where('product_id', $product->id)->findOrFail($variantId);
                        $unitPrice = (float) ($variant->wholesale_price > 0 ? $variant->wholesale_price : $variant->price);
                    } else {
                        $unitPrice = (float) ((float) ($product->wholesale_price ?? 0) > 0 ? $product->wholesale_price : ($product->price ?? 0));
                    }

                    $lineSubtotal = round($qty * $unitPrice, 2);
                    $subtotal += $lineSubtotal;
                    $totalQty += $qty;

                    $preparedItems[] = [
                        'product_id' => $product->id,
                        'variant_id' => $variantId,
                        'qty' => $qty,
                        'trade_offer' => $tradeOffer,
                        'unit_price' => $unitPrice,
                        'subtotal' => $lineSubtotal,
                    ];
                }

                if (empty($preparedItems)) {
                    throw new \RuntimeException('Please add at least one item.');
                }

                $approvedPct = (float) $customer->effective_discount;
                $discount = round(($subtotal * $approvedPct) / 100, 2);
                $grandTotal = max(0, round($subtotal - $discount, 2));

                $booking->items()->delete();
                foreach ($preparedItems as $item) {
                    DistributorShopBookingItem::create([
                        'booking_id' => $booking->id,
                        'product_id' => $item['product_id'],
                        'variant_id' => $item['variant_id'],
                        'qty' => $item['qty'],
                        'trade_offer' => $item['trade_offer'],
                        'unit_price' => $item['unit_price'],
                        'subtotal' => $item['subtotal'],
                    ]);
                }

                $booking->update([
                    'payment_type' => $data['payment_type'] ?? $booking->payment_type,
                    'notes' => $data['notes'] ?? $booking->notes,
                    'total_items' => count($preparedItems),
                    'total_qty' => $totalQty,
                    'subtotal' => $subtotal,
                    'discount' => $discount,
                    'grand_total' => $grandTotal,
                ]);
            });

            return response()->json([
                'success' => true,
                'message' => "Booking {$booking->booking_no} updated successfully.",
                'booking' => $booking->fresh(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
