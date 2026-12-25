@extends('distributor_panel.layout.app')

@section('content')
<div class="container-fluid px-3">
    <div class="card border-0 shadow-sm mb-3" style="border:1px solid #e2e8f0 !important;border-radius:6px;">
        <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h5 class="mb-0 fw-bold" style="font-size:15px;color:#0f172a;">Monthly Booker Performance Report</h5>
                <small class="text-muted">{{ $distributor?->name ?? 'All Distributors' }} · {{ $monthLabel }}</small>
            </div>
            <form method="GET" action="{{ url()->current() }}" class="d-flex align-items-center gap-2 flex-wrap">
                <input type="month" name="month" value="{{ $month }}" class="form-control form-control-sm" style="width:150px;">
                <button type="submit" class="btn btn-sm text-white" style="background:#0f766e;">Apply</button>
                <a href="{{ url('/distributor-portal/live-tracking/monthly-report/export?month=' . $month) }}" class="btn btn-sm btn-outline-success">Export CSV</a>
                <a href="{{ url('/distributor-portal/live-tracking') }}" class="btn btn-sm btn-outline-secondary">Live Map</a>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm" style="border:1px solid #e2e8f0 !important;border-radius:6px;">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0" style="font-size:12px;">
                <thead style="background:#f8fafc;color:#475569;text-transform:uppercase;font-size:10px;letter-spacing:.3px;">
                    <tr>
                        <th class="ps-3">Booker</th>
                        <th class="text-center">Days Present</th>
                        <th class="text-end">Total Hrs</th>
                        <th class="text-end">Avg Hrs/Day</th>
                        <th class="text-end">Distance (km)</th>
                        <th class="text-center">Visits</th>
                        <th class="text-center">Orders</th>
                        <th class="text-center">No Order</th>
                        <th class="text-end">Valid Pings</th>
                        <th class="text-end pe-3">Map</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $r)
                        <tr>
                            <td class="ps-3 fw-semibold">
                                <a href="{{ url('/distributor-portal/live-tracking?booker_user_id=' . $r['booker_id']) }}" class="text-decoration-none" style="color:#0f172a;">
                                    {{ $r['booker_name'] }}
                                </a>
                            </td>
                            <td class="text-center">{{ $r['days_present'] }}</td>
                            <td class="text-end">{{ number_format($r['total_hours'], 1) }} h</td>
                            <td class="text-end">{{ number_format($r['avg_hours'], 1) }} h</td>
                            <td class="text-end fw-semibold" style="color:#0f766e;">{{ number_format($r['distance_km'], 2) }}</td>
                            <td class="text-center">{{ $r['visits'] }}</td>
                            <td class="text-center"><span class="badge bg-success-subtle text-success">{{ $r['ordered'] }}</span></td>
                            <td class="text-center"><span class="badge bg-warning-subtle text-warning">{{ $r['no_order'] }}</span></td>
                            <td class="text-end text-muted">{{ $r['valid_pings'] }}</td>
                            <td class="text-end pe-3">
                                <a href="{{ url('/distributor-portal/live-tracking?booker_user_id=' . $r['booker_id']) }}" class="btn btn-sm py-0 px-2 text-white" style="background:#0f766e;font-size:11px;">View Map</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center py-4 text-muted">No tracking data found for {{ $monthLabel }}.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
