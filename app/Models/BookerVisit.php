<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookerVisit extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'visit_date' => 'date',
        'visited_at' => 'datetime',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function distributor()
    {
        return $this->belongsTo(Distributor::class);
    }

    public function booker()
    {
        return $this->belongsTo(User::class, 'booker_user_id');
    }

    public function customer()
    {
        return $this->belongsTo(DistributorCustomer::class, 'distributor_customer_id');
    }

    public function booking()
    {
        return $this->belongsTo(DistributorShopBooking::class, 'booking_id');
    }
}
