<?php

namespace Database\Seeders;

use App\Models\BookerLocationLog;
use App\Models\BookerVisit;
use App\Models\Distributor;
use App\Models\DistributorCustomer;
use App\Models\DistributorShopBooking;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Live cPanel Demo Seeder:
 * - Uses 1st existing Distributor
 * - Ensures 10 active GPS-pinned customers
 * - Ensures 5 order bookers (including ali@gmail.com)
 * - Seeds last 3 days of realistic neighborhood routes, green shop visits,
 *   red non-customer extra stops, and 1 GPS gap per booker per day.
 *
 * Run on cPanel:
 *   php artisan db:seed --class=LiveDemoSeeder --force
 */
class LiveDemoSeeder extends Seeder
{
    public function run(): void
    {
        $distributor = Distributor::first();
        if (! $distributor) {
            $this->command?->error('No distributor found. Create a distributor first.');
            return;
        }

        $this->command?->info("Seeding for Distributor: {$distributor->name} (ID: {$distributor->id})");

        // 1. Ensure 5 order bookers (starting with ali@gmail.com)
        $bookerDefs = [
            ['email' => 'ali@gmail.com', 'name' => 'Ali'],
            ['email' => 'bilal@prowave.test', 'name' => 'Bilal Ahmed'],
            ['email' => 'usman@prowave.test', 'name' => 'Usman Khan'],
            ['email' => 'saad@prowave.test', 'name' => 'Saad Raza'],
            ['email' => 'hamza@prowave.test', 'name' => 'Hamza Malik'],
        ];

        $bookers = [];
        foreach ($bookerDefs as $def) {
            $user = User::where('email', $def['email'])->first();
            if (! $user) {
                $user = User::create([
                    'name' => $def['name'],
                    'email' => $def['email'],
                    'password' => Hash::make('password123'),
                    'usertype' => 'order_booker',
                    'distributor_id' => $distributor->id,
                ]);
            } elseif (! $user->distributor_id) {
                $user->distributor_id = $distributor->id;
                $user->save();
            }
            $bookers[] = $user;
        }

        // 2. Ensure 10 active customers inside a single Karachi neighborhood cluster
        $baseLat = 24.8607;
        $baseLng = 67.0011;
        $shopDefs = [
            ['Al-Madina Mart',      'Haji Akram',     'Saddar',          'monday',    0.0000,  0.0000, 18500],
            ['Bismillah Store',     'Muhammad Arif',  'Saddar',          'monday',    0.0035,  0.0020, 42000],
            ['Karachi Traders',     'Salman Sheikh',  'Tariq Road',      'tuesday',   0.0065,  0.0045, 12000],
            ['Rehman Super Mart',   'Abdul Rehman',   'Tariq Road',      'tuesday',   0.0090,  0.0015, 55000],
            ['Noor General Store',  'Faisal Noor',    'Bahadurabad',     'wednesday', 0.0075, -0.0030,  8500],
            ['Saeed Cash & Carry',  'Saeed Anwar',    'Bahadurabad',     'wednesday', 0.0040, -0.0055, 29000],
            ['Zainab Karyana',      'Imran Siddiqui', 'PECHS',           'thursday',  0.0010, -0.0040, 15000],
            ['Lucky Provision',     'Tariq Mehmood',  'PECHS',           'friday',   -0.0025, -0.0025, 34000],
            ['New City Mart',       'Kamran Qureshi', 'Lines Area',      'saturday', -0.0040,  0.0020,  6000],
            ['Royal Bakers & Mart', 'Zubair Alam',    'Lines Area',      'saturday', -0.0015,  0.0050, 21500],
        ];

        $aliBooker = $bookers[0]; // ali@gmail.com
        $customers = [];
        foreach ($shopDefs as $idx => $def) {
            [$shopName, $owner, $area, $routeDay, $dLat, $dLng, $balance] = $def;

            $customer = DistributorCustomer::firstOrCreate(
                [
                    'distributor_id' => $distributor->id,
                    'shop_name' => $shopName,
                ],
                [
                    'booker_user_id' => $aliBooker->id,
                    'owner_name' => $owner,
                    'phone' => sprintf('0300%07d', 1000 + $idx),
                    'area' => $area,
                    'address' => "Main {$area} Road, Karachi",
                    'route_day' => $routeDay,
                    'current_balance' => $balance,
                    'status' => 'active',
                    'latitude' => $baseLat + $dLat,
                    'longitude' => $baseLng + $dLng,
                ]
            );
            if ($customer->booker_user_id !== $aliBooker->id) {
                $customer->booker_user_id = $aliBooker->id;
                $customer->save();
            }
            $customers[] = $customer;
        }

        // 3. Seed last 3 days (day before yesterday, yesterday, today) for all 5 bookers
        $dates = [
            now()->subDays(2)->toDateString(),
            now()->subDay()->toDateString(),
            now()->toDateString(),
        ];

        foreach ($bookers as $bIdx => $booker) {
            // Each booker gets 2 unique shops from the 10 customers
            $shop1 = $customers[($bIdx * 2) % count($customers)];
            $shop2 = $customers[($bIdx * 2 + 1) % count($customers)];

            foreach ($dates as $dIdx => $dateStr) {
                // Avoid duplicate seeding if already seeded for this booker+date
                $alreadyHas = BookerLocationLog::where('distributor_id', $distributor->id)
                    ->where('booker_user_id', $booker->id)
                    ->whereDate('recorded_at', $dateStr)
                    ->exists();

                if ($alreadyHas) {
                    continue;
                }

                $this->seedBookerDay($distributor->id, $booker->id, $shop1, $shop2, $dateStr, $bIdx, $dIdx);
            }
        }

        $this->command?->info('LiveDemoSeeder complete: 5 bookers (incl. ali@gmail.com), 10 customers, 3 days of routes & visits.');
    }

    private function seedBookerDay(
        int $distId,
        int $bookerId,
        DistributorCustomer $shop1,
        DistributorCustomer $shop2,
        string $dateStr,
        int $bIdx,
        int $dIdx
    ): void {
        $start = Carbon::parse($dateStr . ' 09:00:00')->addMinutes($bIdx * 10);
        $s1Lat = (float) $shop1->latitude;
        $s1Lng = (float) $shop1->longitude;
        $s2Lat = (float) $shop2->latitude;
        $s2Lng = (float) $shop2->longitude;

        $midLat = ($s1Lat + $s2Lat) / 2;
        $midLng = ($s1Lng + $s2Lng) / 2;
        $redLat = $midLat + 0.0022;
        $redLng = $midLng - 0.0020;

        $timeline = [
            // Moving from start toward Shop 1
            [0,  $s1Lat - 0.0030, $s1Lng - 0.0025, 22],
            [2,  $s1Lat - 0.0015, $s1Lng - 0.0012, 24],
            // Green Stop #1 at Shop 1 (6 min)
            [5,  $s1Lat, $s1Lng, 0],
            [8,  $s1Lat + 0.00004, $s1Lng + 0.00004, 0],
            [11, $s1Lat, $s1Lng, 0],
            // Moving toward Red extra stop
            [14, $midLat, $midLng, 20],
            // Red Non-customer Stop (7 min)
            [17, $redLat, $redLng, 0],
            [21, $redLat + 0.00003, $redLng, 0],
            [24, $redLat, $redLng, 0],
            // 7-minute GPS Gap (24 -> 31)
            [31, $s2Lat - 0.0016, $s2Lng - 0.0010, 26],
            // Green Stop #2 at Shop 2 (6 min)
            [34, $s2Lat, $s2Lng, 0],
            [37, $s2Lat, $s2Lng + 0.00004, 0],
            [40, $s2Lat, $s2Lng, 0],
            // Returning leg
            [44, $s2Lat - 0.0022, $s2Lng - 0.0028, 22],
            [48, $s1Lat - 0.0025, $s1Lng - 0.0020, 18],
        ];

        $battery = max(18, 92 - ($bIdx * 12) - ($dIdx * 3));
        $isCharging = ($bIdx === 0 || $bIdx === 3);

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
                'battery' => $battery,
                'is_charging' => $isCharging,
                'is_mock' => false,
                'is_rejected' => false,
                'recorded_at' => $ts,
                'device_time' => $ts,
            ]);
        }

        $bookingNo = sprintf('DEMO-B%d-%s', $bookerId, str_replace('-', '', $dateStr));
        $grandTotal = 8500 + ($bIdx * 2350) + ($dIdx * 1100);

        $booking = DistributorShopBooking::firstOrCreate(
            ['booking_no' => $bookingNo],
            [
                'distributor_id' => $distId,
                'booker_user_id' => $bookerId,
                'distributor_customer_id' => $shop1->id,
                'booking_date' => $dateStr,
                'payment_type' => $dIdx % 2 === 0 ? 'cash' : 'credit',
                'total_items' => 3,
                'total_qty' => 18,
                'subtotal' => $grandTotal,
                'discount' => 0,
                'grand_total' => $grandTotal,
                'status' => $dIdx === 2 ? 'booked' : 'delivered',
                'notes' => 'Demo order from LiveDemoSeeder',
            ]
        );

        BookerVisit::firstOrCreate(
            [
                'distributor_id' => $distId,
                'booker_user_id' => $bookerId,
                'distributor_customer_id' => $shop1->id,
                'visit_date' => $dateStr,
            ],
            [
                'visit_type' => 'ordered',
                'booking_id' => $booking->id,
                'latitude' => $s1Lat,
                'longitude' => $s1Lng,
                'visited_at' => $start->copy()->addMinutes(6),
            ]
        );

        BookerVisit::firstOrCreate(
            [
                'distributor_id' => $distId,
                'booker_user_id' => $bookerId,
                'distributor_customer_id' => $shop2->id,
                'visit_date' => $dateStr,
            ],
            [
                'visit_type' => 'no_order',
                'no_order_reason' => 'Stock available',
                'latitude' => $s2Lat,
                'longitude' => $s2Lng,
                'visited_at' => $start->copy()->addMinutes(35),
            ]
        );
    }
}
