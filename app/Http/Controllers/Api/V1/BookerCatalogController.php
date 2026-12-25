<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DistributorCustomer;
use App\Models\DistributorShopBooking;
use App\Models\DistributorStock;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookerCatalogController extends Controller
{
    public function customers(Request $request): JsonResponse
    {
        $user = $request->user();
        $distributor = BookerAuthController::resolveDistributor($user);

        if (! $distributor) {
            return response()->json([
                'success' => false,
                'message' => 'No active distributor linked to this account.',
            ], 403);
        }

        $query = DistributorCustomer::with(['tier:id,name,discount_percentage,trade_offer_buy_qty,trade_offer_free_qty'])
            ->where('distributor_id', $distributor->id)
            ->where('status', 'active');

        if ($user->usertype === 'order_booker') {
            $query->where(function ($q) use ($user) {
                $q->where('booker_user_id', $user->id)
                    ->orWhereNull('booker_user_id');
            });
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('shop_name', 'like', "%{$search}%")
                    ->orWhere('owner_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('area', 'like', "%{$search}%");
            });
        }

        if ($request->query('route') === 'today') {
            $todayDay = strtolower(now()->format('l'));
            $query->where('route_day', $todayDay);
        } elseif ($routeDay = strtolower(trim((string) $request->query('route_day', '')))) {
            $query->where('route_day', $routeDay);
        }

        $customers = $query->orderBy('shop_name')
            ->get()
            ->map(fn (DistributorCustomer $c) => $this->formatCustomer($c));

        return response()->json([
            'success' => true,
            'today_day' => strtolower(now()->format('l')),
            'customers' => $customers,
        ]);
    }

    /**
     * 1-time shop geo-tagging by Order Booker.
     * Once locked, only Admin/Distributor can reset it.
     */
    public function geotag(Request $request, int $id): JsonResponse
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
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $customer = DistributorCustomer::where('distributor_id', $distributor->id)
            ->findOrFail($id);

        if ($customer->location_locked_at && $user->usertype === 'order_booker') {
            return response()->json([
                'success' => false,
                'message' => 'Shop location is already locked. Ask Distributor/Admin to reset it.',
            ], 422);
        }

        $customer->update([
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'location_locked_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => "Location locked for {$customer->shop_name}.",
            'customer' => $this->formatCustomer($customer->fresh('tier')),
        ]);
    }

    /**
     * Create a new shop/customer with address & GPS coordinates.
     */
    public function storeCustomer(Request $request): JsonResponse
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
            'shop_name' => ['required', 'string', 'max:200'],
            'owner_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'area' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'route_day' => ['nullable', 'in:monday,tuesday,wednesday,thursday,friday,saturday'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $hasGps = isset($data['latitude'], $data['longitude']);

        $customer = DistributorCustomer::create([
            'distributor_id' => $distributor->id,
            'booker_user_id' => $user->id,
            'shop_name' => $data['shop_name'],
            'owner_name' => $data['owner_name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'area' => $data['area'] ?? null,
            'address' => $data['address'] ?? null,
            'route_day' => $data['route_day'] ?? strtolower(now()->format('l')),
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'location_locked_at' => $hasGps ? now() : null,
            'opening_balance' => 0,
            'current_balance' => 0,
            'status' => 'active',
        ]);

        return response()->json([
            'success' => true,
            'message' => "Shop '{$customer->shop_name}' created successfully.",
            'customer' => $this->formatCustomer($customer->fresh('tier')),
        ], 201);
    }

    public function customerShow(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $distributor = BookerAuthController::resolveDistributor($user);

        if (! $distributor) {
            return response()->json([
                'success' => false,
                'message' => 'No active distributor linked to this account.',
            ], 403);
        }

        $customer = DistributorCustomer::with(['tier:id,name,discount_percentage,trade_offer_buy_qty,trade_offer_free_qty'])
            ->where('distributor_id', $distributor->id)
            ->findOrFail($id);

        $recentBookings = DistributorShopBooking::where('distributor_id', $distributor->id)
            ->where('distributor_customer_id', $customer->id)
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (DistributorShopBooking $b) => [
                'id' => $b->id,
                'booking_no' => $b->booking_no,
                'booking_date' => optional($b->booking_date)->toDateString(),
                'payment_type' => $b->payment_type ?: 'cash',
                'total_items' => (int) $b->total_items,
                'grand_total' => (float) $b->grand_total,
                'status' => $b->status,
            ]);

        return response()->json([
            'success' => true,
            'customer' => $this->formatCustomer($customer),
            'recent_bookings' => $recentBookings,
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $user = $request->user();
        $distributor = BookerAuthController::resolveDistributor($user);

        if (! $distributor) {
            return response()->json([
                'success' => false,
                'message' => 'No active distributor linked to this account.',
            ], 403);
        }

        $stockMap = DistributorStock::where('distributor_id', $distributor->id)
            ->get()
            ->keyBy(fn (DistributorStock $st) => $st->product_id . '_' . ($st->variant_id ?? 0));

        $query = Product::with(['unit:id,name', 'variants', 'category_relation:id,name'])
            ->orderBy('item_name');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('item_name', 'like', "%{$search}%")
                    ->orWhere('item_code', 'like', "%{$search}%");
            });
        }

        if ($categoryId = $request->query('category_id')) {
            $query->where('category_id', $categoryId);
        }

        $categories = [];
        $products = $query->get()->map(function (Product $p) use ($stockMap, &$categories) {
            $catName = $p->category_relation?->name ?? 'General';
            if ($p->category_id && ! isset($categories[$p->category_id])) {
                $categories[$p->category_id] = [
                    'id' => (int) $p->category_id,
                    'name' => $catName,
                ];
            }

            $baseStock = (float) ($stockMap->get($p->id . '_0')?->qty ?? 0);

            $variants = $p->variants->map(function ($v) use ($p, $stockMap) {
                $vStock = (float) ($stockMap->get($p->id . '_' . $v->id)?->qty ?? 0);
                return [
                    'id' => $v->id,
                    'name' => $v->size_label ?: $v->variant_name,
                    'price' => (float) ($v->wholesale_price > 0 ? $v->wholesale_price : $v->price),
                    'retail_price' => (float) $v->price,
                    'stock_qty' => $vStock,
                    'is_default' => (bool) $v->is_default,
                ];
            })->values();

            $totalStock = $variants->isNotEmpty()
                ? (float) $variants->sum('stock_qty') + $baseStock
                : $baseStock;

            $unitPrice = (float) ((float) ($p->wholesale_price ?? 0) > 0 ? $p->wholesale_price : ($p->price ?? 0));

            return [
                'id' => $p->id,
                'code' => $p->item_code,
                'name' => $p->item_name,
                'category_id' => $p->category_id ? (int) $p->category_id : null,
                'category' => $catName,
                'unit' => $p->unit?->name ?? 'Pcs',
                'price' => $unitPrice,
                'retail_price' => (float) ($p->price ?? 0),
                'stock_qty' => $totalStock,
                'image_url' => $p->image ? asset($p->image) : null,
                'variants' => $variants,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'categories' => array_values($categories),
            'products' => $products,
        ]);
    }

    private function formatCustomer(DistributorCustomer $c): array
    {
        $balance = (float) $c->current_balance;
        return [
            'id' => $c->id,
            'shop_name' => $c->shop_name,
            'owner_name' => $c->owner_name ?: 'N/A',
            'phone' => $c->phone ?: '',
            'area' => $c->area ?: '',
            'address' => $c->address ?: '',
            'tier_name' => $c->tier?->name,
            'current_balance' => $balance,
            'has_due' => $balance > 0,
            'due_status' => $balance > 0
                ? 'Due'
                : ($balance < 0 ? 'Advance' : 'Clear'),
            'approved_discount' => (float) $c->effective_discount,
            'trade_offer_buy_qty' => (float) $c->effective_trade_offer_buy_qty,
            'trade_offer_free_qty' => (float) $c->effective_trade_offer_free_qty,
            'scheme_label' => $c->scheme_label,
            'route_day' => $c->route_day,
            'latitude' => $c->latitude !== null ? (float) $c->latitude : null,
            'longitude' => $c->longitude !== null ? (float) $c->longitude : null,
            'is_geotagged' => $c->latitude !== null && $c->longitude !== null,
        ];
    }
}
