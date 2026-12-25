<?php

namespace App\Http\Controllers;

use App\Models\BookerLocationLog;
use App\Models\BookerVisit;
use App\Models\Distributor;
use App\Models\DistributorCustomer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class BookerTrackingController extends Controller
{
    public function index(): View
    {
        $distributor = $this->resolveDistributor();
        $bookers = User::where('usertype', 'order_booker')
            ->when($distributor, fn ($q) => $q->where('distributor_id', $distributor->id))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('distributor_panel.tracking.live', compact('distributor', 'bookers'));
    }

    /**
     * Monthly Booker Performance Report (FRD RP-02 & RP-03).
     */
    public function monthlyReport(Request $request): View
    {
        $user = Auth::user();
        $isAdmin = $user && in_array(strtolower((string) $user->usertype), ['admin', 'super_admin', 'company_admin'], true);
        $distributor = $isAdmin && $request->query('distributor_id')
            ? Distributor::find($request->query('distributor_id'))
            : ($isAdmin ? null : $this->resolveDistributor());

        $month = $request->query('month', now()->format('Y-m'));
        $monthStart = \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $monthLabel = $monthStart->format('F Y');

        $bookers = User::where('usertype', 'order_booker')
            ->when($distributor, fn ($q) => $q->where('distributor_id', $distributor->id))
            ->orderBy('name')
            ->get(['id', 'name']);

        $logsByBooker = BookerLocationLog::where('is_rejected', false)
            ->whereBetween('recorded_at', [$monthStart, $monthEnd])
            ->when($distributor, fn ($q) => $q->where('distributor_id', $distributor->id))
            ->orderBy('recorded_at')
            ->get()
            ->groupBy('booker_user_id');

        $visitsByBooker = BookerVisit::whereBetween('visit_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->when($distributor, fn ($q) => $q->where('distributor_id', $distributor->id))
            ->get()
            ->groupBy('booker_user_id');

        $rows = $bookers->map(function (User $b) use ($logsByBooker, $visitsByBooker) {
            $bLogs = $logsByBooker->get($b->id, collect());
            $bVisits = $visitsByBooker->get($b->id, collect());
            $byDay = $bLogs->groupBy(fn ($l) => $l->recorded_at->toDateString());

            $daysPresent = $byDay->count();
            $totalMinutes = 0;
            $distanceMeters = 0.0;

            foreach ($byDay as $dayLogs) {
                $dayLogs = $dayLogs->values();
                if ($dayLogs->count() >= 2) {
                    $totalMinutes += $dayLogs->first()->recorded_at->diffInMinutes($dayLogs->last()->recorded_at);
                    for ($i = 1; $i < $dayLogs->count(); $i++) {
                        $prev = $dayLogs[$i - 1];
                        $curr = $dayLogs[$i];
                        if ($prev->recorded_at->diffInSeconds($curr->recorded_at) <= 300) {
                            $distanceMeters += $this->haversineMeters(
                                (float) $prev->latitude,
                                (float) $prev->longitude,
                                (float) $curr->latitude,
                                (float) $curr->longitude
                            );
                        }
                    }
                }
            }

            $totalHours = $totalMinutes / 60.0;
            return [
                'booker_id' => $b->id,
                'booker_name' => $b->name,
                'days_present' => $daysPresent,
                'total_hours' => $totalHours,
                'avg_hours' => $daysPresent > 0 ? $totalHours / $daysPresent : 0.0,
                'distance_km' => $distanceMeters / 1000.0,
                'visits' => $bVisits->count(),
                'ordered' => $bVisits->where('visit_type', 'ordered')->count(),
                'no_order' => $bVisits->where('visit_type', 'no_order')->count(),
                'valid_pings' => $bLogs->count(),
            ];
        })->sortByDesc('distance_km')->values();

        return view('distributor_panel.tracking.monthly_report', compact('distributor', 'month', 'monthLabel', 'rows'));
    }

    /**
     * Stream CSV export (opens directly in Excel) for the Monthly Booker Report (FRD FL-05).
     */
    public function monthlyReportExport(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user && in_array(strtolower((string) $user->usertype), ['admin', 'super_admin', 'company_admin'], true);
        $distributor = $isAdmin && $request->query('distributor_id')
            ? Distributor::find($request->query('distributor_id'))
            : ($isAdmin ? null : $this->resolveDistributor());

        $month = $request->query('month', now()->format('Y-m'));
        $monthStart = \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $bookers = User::where('usertype', 'order_booker')
            ->when($distributor, fn ($q) => $q->where('distributor_id', $distributor->id))
            ->orderBy('name')
            ->get(['id', 'name']);

        $logsByBooker = BookerLocationLog::where('is_rejected', false)
            ->whereBetween('recorded_at', [$monthStart, $monthEnd])
            ->when($distributor, fn ($q) => $q->where('distributor_id', $distributor->id))
            ->orderBy('recorded_at')
            ->get()
            ->groupBy('booker_user_id');

        $visitsByBooker = BookerVisit::whereBetween('visit_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->when($distributor, fn ($q) => $q->where('distributor_id', $distributor->id))
            ->get()
            ->groupBy('booker_user_id');

        $filename = "booker-monthly-report-{$month}.csv";

        return response()->streamDownload(function () use ($bookers, $logsByBooker, $visitsByBooker) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Booker', 'Days Present', 'Total Hours', 'Avg Hours/Day', 'Distance (km)', 'Visits', 'Orders', 'No Order', 'Valid Pings']);
            foreach ($bookers as $b) {
                $bLogs = $logsByBooker->get($b->id, collect());
                $bVisits = $visitsByBooker->get($b->id, collect());
                $byDay = $bLogs->groupBy(fn ($l) => $l->recorded_at->toDateString());
                $daysPresent = $byDay->count();
                $totalMinutes = 0;
                $distanceMeters = 0.0;
                foreach ($byDay as $dayLogs) {
                    $dayLogs = $dayLogs->values();
                    if ($dayLogs->count() >= 2) {
                        $totalMinutes += $dayLogs->first()->recorded_at->diffInMinutes($dayLogs->last()->recorded_at);
                        for ($i = 1; $i < $dayLogs->count(); $i++) {
                            $prev = $dayLogs[$i - 1];
                            $curr = $dayLogs[$i];
                            if ($prev->recorded_at->diffInSeconds($curr->recorded_at) <= 300) {
                                $distanceMeters += $this->haversineMeters((float) $prev->latitude, (float) $prev->longitude, (float) $curr->latitude, (float) $curr->longitude);
                            }
                        }
                    }
                }
                $totalHours = $totalMinutes / 60.0;
                fputcsv($out, [
                    $b->name,
                    $daysPresent,
                    number_format($totalHours, 1, '.', ''),
                    number_format($daysPresent > 0 ? $totalHours / $daysPresent : 0, 1, '.', ''),
                    number_format($distanceMeters / 1000.0, 2, '.', ''),
                    $bVisits->count(),
                    $bVisits->where('visit_type', 'ordered')->count(),
                    $bVisits->where('visit_type', 'no_order')->count(),
                    $bLogs->count(),
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function data(Request $request): JsonResponse
    {
        $user = Auth::user();
        $isAdmin = $user && in_array(strtolower((string) $user->usertype), ['admin', 'super_admin', 'company_admin'], true);
        $distributor = $isAdmin && $request->query('distributor_id')
            ? Distributor::find($request->query('distributor_id'))
            : ($isAdmin ? null : $this->resolveDistributor());

        $date = $request->query('date', now()->toDateString());
        $bookerId = $request->query('booker_user_id');

        $allLocLogs = BookerLocationLog::with('booker:id,name')
            ->whereDate('recorded_at', $date)
            ->when($distributor, fn ($q) => $q->where('distributor_id', $distributor->id))
            ->when($bookerId, fn ($q) => $q->where('booker_user_id', $bookerId))
            ->orderBy('recorded_at')
            ->get();

        $validLogs = $allLocLogs->where('is_rejected', false)->values();
        $mockCount = $allLocLogs->where('is_mock', true)->count();
        $rejectedCount = $allLocLogs->where('is_rejected', true)->count();

        $visitQuery = BookerVisit::with(['customer:id,shop_name,area,latitude,longitude', 'booker:id,name', 'booking:id,booking_no,grand_total'])
            ->whereDate('visit_date', $date)
            ->when($distributor, fn ($q) => $q->where('distributor_id', $distributor->id))
            ->when($bookerId, fn ($q) => $q->where('booker_user_id', $bookerId))
            ->latest('visited_at');

        $visitsList = $visitQuery->get();
        $visitsByCustomer = $visitsList->groupBy('distributor_customer_id');
        $selectedDayName = strtolower(\Illuminate\Support\Carbon::parse($date)->format('l'));

        $shops = DistributorCustomer::where('status', 'active')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->when($distributor, fn ($q) => $q->where('distributor_id', $distributor->id))
            ->when($bookerId, fn ($q) => $q->where('booker_user_id', $bookerId))
            ->get(['id', 'shop_name', 'owner_name', 'area', 'address', 'route_day', 'current_balance', 'latitude', 'longitude', 'created_at'])
            ->map(function (DistributorCustomer $s) use ($visitsByCustomer, $date, $selectedDayName) {
                $custVisits = $visitsByCustomer->get($s->id, collect());
                $hasOrder = $custVisits->where('visit_type', 'ordered')->isNotEmpty();
                $hasNoOrder = $custVisits->where('visit_type', 'no_order')->isNotEmpty();
                $isNew = $s->created_at && $s->created_at->toDateString() === $date;
                $isPlannedToday = strtolower((string) $s->route_day) === $selectedDayName;

                if ($hasOrder) {
                    $visitTag = 'order';
                } elseif ($hasNoOrder) {
                    $visitTag = 'no_order';
                } elseif ($custVisits->isNotEmpty()) {
                    $visitTag = 'visited';
                } elseif ($isPlannedToday && $date < now()->toDateString()) {
                    $visitTag = 'missed';
                } else {
                    $visitTag = 'pending';
                }

                $latestVisit = $custVisits->first();
                return [
                    'id' => $s->id,
                    'shop_name' => $s->shop_name,
                    'owner_name' => $s->owner_name,
                    'area' => $s->area,
                    'address' => $s->address,
                    'route_day' => $s->route_day,
                    'current_balance' => (float) $s->current_balance,
                    'latitude' => (float) $s->latitude,
                    'longitude' => (float) $s->longitude,
                    'visit_tag' => $visitTag,
                    'is_new' => $isNew,
                    'no_order_reason' => $latestVisit?->no_order_reason,
                    'order_amount' => (float) ($latestVisit?->booking?->grand_total ?? 0),
                ];
            })->values();

        $visits = $visitsList->map(function (BookerVisit $v) {
            $distance = null;
            $verification = 'untagged';

            if ($v->latitude && $v->longitude && $v->customer?->latitude && $v->customer?->longitude) {
                $distance = $this->haversineMeters(
                    (float) $v->latitude,
                    (float) $v->longitude,
                    (float) $v->customer->latitude,
                    (float) $v->customer->longitude
                );
                $verification = $distance <= 50 ? 'verified' : 'far';
            }

            return [
                'id' => $v->id,
                'booker_user_id' => $v->booker_user_id,
                'booker_name' => $v->booker?->name ?? 'Booker',
                'shop_name' => $v->customer?->shop_name ?? 'Shop',
                'area' => $v->customer?->area ?? '',
                'visit_type' => $v->visit_type,
                'no_order_reason' => $v->no_order_reason,
                'booking_no' => $v->booking?->booking_no,
                'latitude' => $v->latitude ? (float) $v->latitude : null,
                'longitude' => $v->longitude ? (float) $v->longitude : null,
                'distance_meters' => $distance !== null ? round($distance) : null,
                'verification' => $verification,
                'visited_at' => optional($v->visited_at)->format('h:i A'),
            ];
        })->values();

        // Group valid points by booker to compute status, distance, gaps, and stops
        $bookerStatuses = [];
        $stops = [];
        $gaps = [];
        $totalDistanceMeters = 0.0;

        foreach ($validLogs->groupBy('booker_user_id') as $bId => $bLogs) {
            $bLogs = $bLogs->values();
            $last = $bLogs->last();
            $minsAgo = $last ? $last->recorded_at->diffInMinutes(now()) : null;

            $status = 'off_duty';
            if ($last) {
                if ($date === now()->toDateString()) {
                    $status = $minsAgo <= 2 ? 'live' : ($minsAgo <= 10 ? 'delayed' : 'offline');
                } else {
                    $status = 'offline';
                }
            }

            $bookerStatuses[] = [
                'booker_user_id' => (int) $bId,
                'booker_name' => $last?->booker?->name ?? 'Booker',
                'status' => $status,
                'minutes_since_update' => $minsAgo,
                'last_lat' => $last ? (float) $last->latitude : null,
                'last_lng' => $last ? (float) $last->longitude : null,
                'speed' => $last?->speed,
                'heading' => $last?->heading,
                'battery' => $last?->battery,
                'is_charging' => (bool) ($last?->is_charging ?? false),
                'last_updated_at' => optional($last?->recorded_at)->format('h:i A'),
            ];

            // Compute distance & gaps (> 5 minutes between consecutive valid points)
            for ($i = 1; $i < $bLogs->count(); $i++) {
                $prev = $bLogs[$i - 1];
                $curr = $bLogs[$i];
                $gapSeconds = $prev->recorded_at->diffInSeconds($curr->recorded_at);

                if ($gapSeconds > 300) {
                    $gaps[] = [
                        'booker_user_id' => (int) $bId,
                        'booker_name' => $curr->booker?->name ?? 'Booker',
                        'from_lat' => (float) $prev->latitude,
                        'from_lng' => (float) $prev->longitude,
                        'to_lat' => (float) $curr->latitude,
                        'to_lng' => (float) $curr->longitude,
                        'duration_minutes' => round($gapSeconds / 60, 1),
                        'from_time' => $prev->recorded_at->format('h:i A'),
                        'to_time' => $curr->recorded_at->format('h:i A'),
                    ];
                } else {
                    $totalDistanceMeters += $this->haversineMeters(
                        (float) $prev->latitude,
                        (float) $prev->longitude,
                        (float) $curr->latitude,
                        (float) $curr->longitude
                    );
                }
            }

            // Detect stops: 50 m radius for >= 2 minutes (FRD RH-02..RH-04)
            $stops = array_merge($stops, $this->detectStops($bLogs->all(), $shops->all(), $visits->where('booker_user_id', (int) $bId)->all()));
        }

        $points = $validLogs->map(fn (BookerLocationLog $l) => [
            'id' => $l->id,
            'booker_user_id' => $l->booker_user_id,
            'booker_name' => $l->booker?->name ?? 'Booker',
            'latitude' => (float) $l->latitude,
            'longitude' => (float) $l->longitude,
            'accuracy' => $l->accuracy,
            'speed' => $l->speed,
            'heading' => $l->heading,
            'battery' => $l->battery,
            'recorded_at' => optional($l->recorded_at)->format('h:i A'),
        ])->values();

        return response()->json([
            'date' => $date,
            'points' => $points,
            'visits' => $visits,
            'shops' => $shops,
            'booker_statuses' => $bookerStatuses,
            'stops' => $stops,
            'gaps' => $gaps,
            'summary' => [
                'pings' => $validLogs->count(),
                'rejected_pings' => $rejectedCount,
                'mock_flags' => $mockCount,
                'distance_km' => round($totalDistanceMeters / 1000, 2),
                'stops' => count($stops),
                'customer_stops' => collect($stops)->where('type', 'customer_visit')->count(),
                'non_customer_stops' => collect($stops)->where('type', 'non_customer_stop')->count(),
                'gaps' => count($gaps),
                'visits' => $visits->count(),
                'ordered' => $visits->where('visit_type', 'ordered')->count(),
                'no_order' => $visits->where('visit_type', 'no_order')->count(),
                'shops_mapped' => $shops->count(),
            ],
        ]);
    }

    /**
     * Cluster consecutive points within 50 m for >= 2 minutes into green/red stops.
     */
    private function detectStops(array $logs, array $shops, array $visits = []): array
    {
        $stops = [];
        $count = count($logs);
        if ($count < 2) {
            return $stops;
        }

        $anchor = $logs[0];
        $clusterEnd = $logs[0];

        for ($i = 1; $i < $count; $i++) {
            $pt = $logs[$i];
            $dist = $this->haversineMeters(
                (float) $anchor->latitude,
                (float) $anchor->longitude,
                (float) $pt->latitude,
                (float) $pt->longitude
            );

            if ($dist <= 50.0) {
                $clusterEnd = $pt;
            } else {
                $durationMin = $anchor->recorded_at->diffInMinutes($clusterEnd->recorded_at);
                if ($durationMin >= 2) {
                    $stops[] = $this->buildStop($anchor, $clusterEnd, $durationMin, $shops, $visits);
                }
                $anchor = $pt;
                $clusterEnd = $pt;
            }
        }

        $durationMin = $anchor->recorded_at->diffInMinutes($clusterEnd->recorded_at);
        if ($durationMin >= 2) {
            $stops[] = $this->buildStop($anchor, $clusterEnd, $durationMin, $shops, $visits);
        }

        return $stops;
    }

    private function buildStop(BookerLocationLog $start, BookerLocationLog $end, int $durationMin, array $shops, array $visits = []): array
    {
        $lat = (float) $start->latitude;
        $lng = (float) $start->longitude;
        $matchedShopName = null;

        // 1. Prefer recorded visit match within 50 m
        foreach ($visits as $visit) {
            if (! empty($visit['latitude']) && ! empty($visit['longitude'])) {
                $d = $this->haversineMeters($lat, $lng, (float) $visit['latitude'], (float) $visit['longitude']);
                if ($d <= 50.0) {
                    $matchedShopName = $visit['shop_name'] ?? 'Customer Visit';
                    break;
                }
            }
        }

        // 2. Fallback to active shop pin within 50 m
        if (! $matchedShopName) {
            foreach ($shops as $shop) {
                $d = $this->haversineMeters($lat, $lng, (float) $shop['latitude'], (float) $shop['longitude']);
                if ($d <= 50.0) {
                    $matchedShopName = $shop['shop_name'] ?? 'Customer Shop';
                    break;
                }
            }
        }

        return [
            'booker_user_id' => $start->booker_user_id,
            'booker_name' => $start->booker?->name ?? 'Booker',
            'latitude' => $lat,
            'longitude' => $lng,
            'start_time' => $start->recorded_at->format('h:i A'),
            'end_time' => $end->recorded_at->format('h:i A'),
            'duration_minutes' => $durationMin,
            'type' => $matchedShopName ? 'customer_visit' : 'non_customer_stop',
            'marker_color' => $matchedShopName ? 'green' : 'red',
            'shop_name' => $matchedShopName,
        ];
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

    private function resolveDistributor(): ?Distributor
    {
        $user = Auth::user();
        if (! $user) {
            return null;
        }
        if ($user->distributor_id) {
            return Distributor::find($user->distributor_id);
        }
        return Distributor::where('user_id', $user->id)->first() ?? Distributor::first();
    }
}
