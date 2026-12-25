<?php

namespace Database\Seeders;

use App\Models\BookerLocationLog;
use App\Models\BookerVisit;
use App\Models\Distributor;
use App\Models\DistributorCustomer;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Seeds a tight, realistic 2-3 km same-neighborhood loop route
 * for the first order booker of each distributor (yesterday & today).
 */
class RealisticRouteDemoSeeder extends Seeder
{
    public function run(): void
    {
        $distributors = Distributor::all();
        if ($distributors->isEmpty()) {
            $this->command?->warn('No distributor found.');
            return;
        }

        foreach ($distributors as $dist) {
            $booker = User::where('distributor_id', $dist->id)
                ->where('usertype', 'order_booker')
                ->orderBy('id')
                ->first();

            if (! $booker) {
                continue;
            }

            // Pick a single Karachi shop (or fallback to first shop) and build the loop nearby
            $shop1 = DistributorCustomer::where('distributor_id', $dist->id)
                ->where('shop_name', 'like', 'Demo Shop %')
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->first();

            if (! $shop1) {
                continue;
            }

            $shop2 = DistributorCustomer::where('distributor_id', $dist->id)
                ->where('shop_name', 'like', 'Demo Shop %')
                ->where('id', '!=', $shop1->id)
                ->whereBetween('latitude', [$shop1->latitude - 0.015, $shop1->latitude + 0.015])
                ->whereBetween('longitude', [$shop1->longitude - 0.015, $shop1->longitude + 0.015])
                ->first() ?? $shop1;

            // Remove old logs & visits for this booker on yesterday & today so no cross-city straight line appears
            $dates = [now()->subDay()->toDateString(), now()->toDateString()];
            foreach ($dates as $dateStr) {
                BookerLocationLog::where('distributor_id', $dist->id)
                    ->where('booker_user_id', $booker->id)
                    ->whereDate('recorded_at', $dateStr)
                    ->delete();

                BookerVisit::where('distributor_id', $dist->id)
                    ->where('booker_user_id', $booker->id)
                    ->where('visit_date', $dateStr)
                    ->delete();

                $this->seedLoopRoute($dist->id, $booker->id, $shop1, $shop2, $dateStr);
            }

            $this->command?->info("Seeded clean city loop route for {$dist->name} -> {$booker->name}");
        }
    }

    private function seedLoopRoute(
        int $distId,
        int $bookerId,
        DistributorCustomer $shop1,
        DistributorCustomer $shop2,
        string $dateStr
    ): void {
        $start = Carbon::parse($dateStr . ' 09:00:00');
        $bLat = (float) $shop1->latitude;
        $bLng = (float) $shop1->longitude;

        $timeline = [
            // Start
            [0,  $bLat - 0.004, $bLng - 0.004, 20],
            [2,  $bLat - 0.002, $bLng - 0.003, 24],
            [4,  $bLat - 0.001, $bLng - 0.001, 18],
            // Green Stop #1 at Shop 1 (6 min)
            [6,  $bLat, $bLng, 0],
            [9,  $bLat + 0.00004, $bLng + 0.00004, 0],
            [12, $bLat, $bLng, 0],
            // Turn east along street
            [14, $bLat + 0.001, $bLng + 0.003, 25],
            [16, $bLat + 0.002, $bLng + 0.006, 22],
            // Red Extra Stop #1 (7 min)
            [18, $bLat + 0.003, $bLng + 0.007, 0],
            [22, $bLat + 0.00304, $bLng + 0.00704, 0],
            [25, $bLat + 0.003, $bLng + 0.007, 0],
            // Turn north (small 6-min GPS gap)
            [31, $bLat + 0.006, $bLng + 0.005, 26],
            // Green Stop #2 near Shop 2 (6 min)
            [34, $bLat + 0.007, $bLng + 0.002, 0],
            [37, $bLat + 0.00704, $bLng + 0.002, 0],
            [40, $bLat + 0.007, $bLng + 0.002, 0],
            // Loop back west & south toward start
            [43, $bLat + 0.005, $bLng - 0.002, 24],
            [46, $bLat + 0.002, $bLng - 0.004, 22],
            [49, $bLat - 0.001, $bLng - 0.005, 20],
            [52, $bLat - 0.003, $bLng - 0.004, 18],
        ];

        foreach ($timeline as [$min, $lat, $lng, $speed]) {
            $ts = $start->copy()->addMinutes($min);
            BookerLocationLog::create([
                'distributor_id' => $distId,
                'booker_user_id' => $bookerId,
                'client_uuid' => (string) Str::uuid(),
                'latitude' => $lat,
                'longitude' => $lng,
                'accuracy' => 8.0,
                'speed' => $speed,
                'heading' => 45.0,
                'battery' => 76,
                'is_charging' => false,
                'is_mock' => false,
                'is_rejected' => false,
                'recorded_at' => $ts,
                'device_time' => $ts,
            ]);
        }

        BookerVisit::create([
            'distributor_id' => $distId,
            'booker_user_id' => $bookerId,
            'distributor_customer_id' => $shop1->id,
            'visit_date' => $dateStr,
            'visit_type' => 'ordered',
            'latitude' => $bLat,
            'longitude' => $bLng,
            'visited_at' => $start->copy()->addMinutes(7),
        ]);

        BookerVisit::create([
            'distributor_id' => $distId,
            'booker_user_id' => $bookerId,
            'distributor_customer_id' => $shop2->id,
            'visit_date' => $dateStr,
            'visit_type' => 'no_order',
            'no_order_reason' => 'Stock already available',
            'latitude' => $bLat + 0.007,
            'longitude' => $bLng + 0.002,
            'visited_at' => $start->copy()->addMinutes(35),
        ]);
    }
}
