<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Distributor;
use App\Models\DistributorCustomer;
use App\Models\DistributorStock;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Separate Seeder:
 * - Adds 10 sample products + distributor stock for the 1st distributor
 * - Adds 10 active GPS-pinned customers assigned to ali@gmail.com (or 1st booker)
 *
 * Run on cPanel:
 *   php artisan db:seed --class=ProductsAndCustomersSeeder --force
 */
class ProductsAndCustomersSeeder extends Seeder
{
    public function run(): void
    {
        $distributor = Distributor::first();
        if (! $distributor) {
            $this->command?->error('No distributor found. Create a distributor first.');
            return;
        }

        $booker = User::where('email', 'ali@gmail.com')->first()
            ?? User::where('distributor_id', $distributor->id)->where('usertype', 'order_booker')->first();

        // Ensure default category & unit exist
        $category = Category::firstOrCreate(['name' => 'General FMCG']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs']);

        // 1. Seed 10 products + distributor stock
        $productDefs = [
            ['SKU-PW-101', 'Cooking Oil 1L Pouch',     560, 520, 140],
            ['SKU-PW-102', 'Banaspati Ghee 1kg Box',   580, 545, 95],
            ['SKU-PW-103', 'Black Tea 200g Pack',      360, 340, 120],
            ['SKU-PW-104', 'Laundry Detergent 1kg',    480, 450, 80],
            ['SKU-PW-105', 'Basmati Rice 5kg Bag',    1650, 1520, 60],
            ['SKU-PW-106', 'Refined Sugar 1kg Pack',   175, 162, 200],
            ['SKU-PW-107', 'Dishwash Bar 250g',         95,  85, 180],
            ['SKU-PW-108', 'Biscuit Family Pack',      120, 108, 150],
            ['SKU-PW-109', 'Mineral Water 1.5L',        90,  78, 220],
            ['SKU-PW-110', 'Milk Powder 400g Tin',     720, 680, 75],
        ];

        foreach ($productDefs as [$code, $name, $retail, $wholesale, $stockQty]) {
            $product = Product::firstOrCreate(
                ['item_code' => $code],
                [
                    'item_name' => $name,
                    'category_id' => $category->id,
                    'unit_id' => $unit->id,
                    'price' => $retail,
                    'wholesale_price' => $wholesale,
                ]
            );

            DistributorStock::firstOrCreate(
                [
                    'distributor_id' => $distributor->id,
                    'product_id' => $product->id,
                    'variant_id' => null,
                ],
                [
                    'qty' => $stockQty,
                ]
            );
        }

        // 2. Seed 10 active GPS-pinned customers
        $baseLat = 24.8607;
        $baseLng = 67.0011;
        $customerDefs = [
            ['Al-Madina Mart',      'Haji Akram',     'Saddar',       'monday',    0.0000,  0.0000, 18500],
            ['Bismillah Store',     'Muhammad Arif',  'Saddar',       'monday',    0.0035,  0.0020, 42000],
            ['Karachi Traders',     'Salman Sheikh',  'Tariq Road',   'tuesday',   0.0065,  0.0045, 12000],
            ['Rehman Super Mart',   'Abdul Rehman',   'Tariq Road',   'tuesday',   0.0090,  0.0015, 55000],
            ['Noor General Store',  'Faisal Noor',    'Bahadurabad',  'wednesday', 0.0075, -0.0030,  8500],
            ['Saeed Cash & Carry',  'Saeed Anwar',    'Bahadurabad',  'wednesday', 0.0040, -0.0055, 29000],
            ['Zainab Karyana',      'Imran Siddiqui', 'PECHS',        'thursday',  0.0010, -0.0040, 15000],
            ['Lucky Provision',     'Tariq Mehmood',  'PECHS',        'friday',   -0.0025, -0.0025, 34000],
            ['New City Mart',       'Kamran Qureshi', 'Lines Area',   'saturday', -0.0040,  0.0020,  6000],
            ['Royal Bakers & Mart', 'Zubair Alam',    'Lines Area',   'saturday', -0.0015,  0.0050, 21500],
        ];

        foreach ($customerDefs as $idx => [$shopName, $owner, $area, $routeDay, $dLat, $dLng, $balance]) {
            DistributorCustomer::firstOrCreate(
                [
                    'distributor_id' => $distributor->id,
                    'shop_name' => $shopName,
                ],
                [
                    'booker_user_id' => $booker?->id,
                    'owner_name' => $owner,
                    'phone' => sprintf('0300%07d', 2000 + $idx),
                    'area' => $area,
                    'address' => "Main {$area} Road, Karachi",
                    'route_day' => $routeDay,
                    'current_balance' => $balance,
                    'status' => 'active',
                    'latitude' => $baseLat + $dLat,
                    'longitude' => $baseLng + $dLng,
                ]
            );
        }

        $this->command?->info('ProductsAndCustomersSeeder complete: 10 products (+ stock) & 10 customers.');
    }
}
