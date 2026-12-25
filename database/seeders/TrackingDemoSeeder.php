<?php

namespace Database\Seeders;

use App\Models\BookerLocationLog;
use App\Models\BookerVisit;
use App\Models\Distributor;
use App\Models\DistributorCustomer;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Labelled demo seeder for Testing Tracking Module:
 * 20 order bookers, 1,000 customers, sample GPS pings & visits.
 * Run: php artisan db:seed --class=TrackingDemoSeeder
 */
class TrackingDemoSeeder extends Seeder
{
    public function run(): void
    {
        $distributors = Distributor::all();
        if ($distributors->isEmpty()) {
            $this->command?->warn('No distributor found. Create a distributor first.');
            return;
        }

        $routeDays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
        $areas = ['Main Bazaar', 'Saddar', 'Clifton', 'Gulshan', 'Korangi', 'Nazimabad', 'North Nazimabad', 'Tariq Road'];

        foreach ($distributors as $distributor) {
            if (DistributorCustomer::where('distributor_id', $distributor->id)->where('shop_name', 'like', 'Demo Shop %')->exists()) {
                $this->command?->info("Skipping {$distributor->name} (already seeded).");
                continue;
            }
            $this->seedForDistributor($distributor, $routeDays, $areas);
        }
    }

    private function seedForDistributor(Distributor $distributor, array $routeDays, array $areas): void
    {

        // 1. Create 20 demo order bookers
        $bookers = [];
        for ($i = 1; $i <= 20; $i++) {
            $email = sprintf('demo.d%d.booker%02d@prowave.test', $distributor->id, $i);
            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => sprintf('Demo Booker %02d', $i),
                    'password' => Hash::make('password123'),
                    'usertype' => 'order_booker',
                    'distributor_id' => $distributor->id,
                ]
            );
            $bookers[] = $user;
        }

        // 2. Create 1,000 demo customers with GPS coordinates
        $customers = [];
        $existingCount = DistributorCustomer::where('distributor_id', $distributor->id)
            ->where('shop_name', 'like', 'Demo Shop %')
            ->count();

        for ($c = $existingCount + 1; $c <= 1000; $c++) {
            $booker = $bookers[($c - 1) % count($bookers)];
            $lat = 24.8000 + (mt_rand(0, 1400) / 10000.0);
            $lng = 66.9800 + (mt_rand(0, 1600) / 10000.0);

            $customers[] = DistributorCustomer::create([
                'distributor_id' => $distributor->id,
                'booker_user_id' => $booker->id,
                'shop_name' => sprintf('Demo Shop %04d', $c),
                'owner_name' => 'Owner ' . $c,
                'phone' => sprintf('0300%07d', $c),
                'area' => $areas[$c % count($areas)],
                'address' => 'Street ' . (($c % 25) + 1) . ', Karachi',
                'route_day' => $routeDays[$c % count($routeDays)],
                'current_balance' => mt_rand(0, 65000),
                'status' => 'active',
                'latitude' => $lat,
                'longitude' => $lng,
            ]);
        }

        // 3. Seed GPS route pings for today (first 5 points per booker)
        $now = now();
        foreach ($bookers as $idx => $booker) {
            $baseLat = 24.8400 + ($idx * 0.004);
            $baseLng = 67.0000 + ($idx * 0.003);
            $minutesBack = ($idx % 3 === 0) ? 0 : (($idx % 3 === 1) ? 5 : 15); // Mix of live, delayed, offline

            for ($p = 0; $p < 5; $p++) {
                $recordedAt = $now->copy()->subMinutes($minutesBack + ((4 - $p) * 2));
                BookerLocationLog::create([
                    'distributor_id' => $distributor->id,
                    'booker_user_id' => $booker->id,
                    'client_uuid' => (string) Str::uuid(),
                    'latitude' => $baseLat + ($p * 0.0008),
                    'longitude' => $baseLng + ($p * 0.0008),
                    'accuracy' => 10.0,
                    'speed' => 18.5,
                    'heading' => 45.0,
                    'battery' => $idx % 5 === 0 ? 15 : mt_rand(35, 98),
                    'is_charging' => $idx % 4 === 0,
                    'is_mock' => false,
                    'is_rejected' => false,
                    'recorded_at' => $recordedAt,
                    'device_time' => $recordedAt,
                ]);
            }
        }

        // 4. Seed sample visits for today
        $sampleShops = DistributorCustomer::where('distributor_id', $distributor->id)
            ->where('shop_name', 'like', 'Demo Shop %')
            ->limit(25)
            ->get();

        foreach ($sampleShops as $idx => $shop) {
            $type = $idx % 3 === 0 ? 'no_order' : 'ordered';
            BookerVisit::create([
                'distributor_id' => $distributor->id,
                'booker_user_id' => $shop->booker_user_id,
                'distributor_customer_id' => $shop->id,
                'visit_date' => $now->toDateString(),
                'visit_type' => $type,
                'no_order_reason' => $type === 'no_order' ? 'Shop closed' : null,
                'latitude' => $shop->latitude,
                'longitude' => $shop->longitude,
                'visited_at' => $now->copy()->subMinutes(mt_rand(10, 180)),
            ]);
        }

        $this->command?->info('TrackingDemoSeeder complete: 20 bookers, 1,000 customers, sample GPS pings & visits.');
    }
}
