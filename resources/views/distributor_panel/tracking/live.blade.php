@extends('distributor_panel.layout.app')

@section('content')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" />
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" />
<style>
    .pw-track-wrap {
        --primary: #0F766E;
        --primary-soft: #E6F4F2;
        --green: #059669;
        --green-soft: #ECFDF5;
        --amber: #D97706;
        --amber-soft: #FFFBEB;
        --red: #DC2626;
        --blue: #2563EB;
        --blue-soft: #EFF6FF;
        --grey: #64748B;
        --grey-soft: #F1F5F9;
        --dark-grey: #334155;
        --border: #E2E8F0;
        --page: #F8FAFC;
        --surface: #FFFFFF;
        --text: #0F172A;
        border: 1px solid var(--border);
        border-radius: 6px;
        background: var(--surface);
        overflow: hidden;
        margin: 0 12px;
        font-size: 12px;
        color: var(--text);
    }
    .pw-track-bar {
        display: flex; align-items: center; justify-content: space-between; gap: 8px;
        padding: 8px 12px; background: var(--surface); border-bottom: 1px solid var(--border); flex-wrap: wrap;
    }
    .pw-track-title { font-size: 14px; font-weight: 700; color: var(--text); }
    .pw-track-sub { font-size: 11px; color: var(--grey); }
    .pw-track-bar select, .pw-track-bar input {
        height: 32px; padding: 0 8px; border: 1px solid var(--border); border-radius: 4px; font-size: 12px; background: #fff;
    }
    .pw-btn-primary { height: 32px; padding: 0 12px; border: none; border-radius: 4px; background: var(--primary); color: #fff; font-weight: 600; font-size: 12px; cursor: pointer; }
    .pw-btn-light { height: 28px; padding: 0 8px; border: 1px solid var(--border); border-radius: 4px; background: #fff; color: var(--text); font-weight: 600; font-size: 11px; cursor: pointer; box-shadow: 0 1px 3px rgba(0,0,0,.15); }
    .pw-btn-light.on { background: var(--primary); color: #fff; border-color: var(--primary); }
    .pw-kpi-strip {
        display: grid; grid-template-columns: repeat(8, 1fr); gap: 6px;
        padding: 6px 10px; background: var(--page); border-bottom: 1px solid var(--border);
    }
    .pw-kpi {
        border: 1px solid var(--border); border-radius: 4px; padding: 4px 8px;
        background: var(--surface); cursor: pointer; min-width: 0;
    }
    .pw-kpi:hover, .pw-kpi.active { border-color: var(--primary); background: var(--primary-soft); }
    .pw-kpi-label { font-size: 10px; color: var(--grey); text-transform: uppercase; letter-spacing: .3px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pw-kpi-val { font-size: 14px; font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .pw-track-main { display: flex; height: calc(100vh - 230px); min-height: 460px; width: 100%; overflow: hidden; }
    .pw-panel { width: 300px; flex-shrink: 0; background: var(--surface); border-right: 1px solid var(--border); display: flex; flex-direction: column; overflow: hidden; transition: width .15s ease; }
    .pw-panel.collapsed { width: 0; border-right: none; }
    .pw-panel-tabs { display: grid; grid-template-columns: repeat(3, 1fr); border-bottom: 1px solid var(--border); background: var(--page); flex-shrink: 0; }
    .pw-panel-tab { height: 34px; border: none; background: transparent; font-size: 11px; font-weight: 700; color: var(--grey); cursor: pointer; border-bottom: 2px solid transparent; }
    .pw-panel-tab.active { color: var(--primary); border-bottom-color: var(--primary); background: var(--surface); }
    .pw-panel-body { flex: 1; overflow-y: auto; padding: 8px; }
    .pw-map-wrap { flex: 1; position: relative; min-width: 0; height: 100%; }
    #map { width: 100%; height: 100%; }
    .pw-map-toolbar { position: absolute; top: 10px; left: 54px; z-index: 500; display: flex; gap: 6px; flex-wrap: wrap; max-width: calc(100% - 64px); }
    .pw-legend { position: absolute; bottom: 14px; right: 10px; z-index: 500; background: rgba(255,255,255,.96); border: 1px solid var(--border); border-radius: 4px; padding: 6px 8px; font-size: 11px; min-width: 165px; box-shadow: 0 1px 4px rgba(0,0,0,.12); }
    .pw-legend-row { display: flex; align-items: center; justify-content: space-between; gap: 6px; padding: 2px 0; }
    .pw-dot { width: 9px; height: 9px; border-radius: 50%; display: inline-block; flex-shrink: 0; }
    .pw-item { border: 1px solid var(--border); border-radius: 4px; padding: 7px 8px; margin-bottom: 6px; cursor: pointer; background: var(--surface); }
    .pw-item:hover, .pw-item.selected { border-color: var(--primary); background: var(--primary-soft); }
    .pw-row-between { display: flex; align-items: center; justify-content: space-between; gap: 6px; }
    .pw-item-title { font-weight: 700; font-size: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pw-item-sub { font-size: 11px; color: var(--grey); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pw-chip { display: inline-block; padding: 1px 5px; border-radius: 4px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .2px; }
    .chip-live { background: var(--green-soft); color: var(--green); border: 1px solid #a7f3d0; }
    .chip-delayed { background: var(--amber-soft); color: var(--amber); border: 1px solid #fde68a; }
    .chip-offline { background: var(--grey-soft); color: var(--dark-grey); border: 1px solid var(--border); }
    .chip-pending { background: var(--grey-soft); color: var(--grey); }
    .chip-visited { background: var(--primary-soft); color: var(--primary); }
    .chip-order { background: var(--green-soft); color: var(--green); }
    .chip-no_order { background: var(--amber-soft); color: var(--amber); }
    .chip-missed { background: #e2e8f0; color: var(--dark-grey); }
    .chip-new { background: var(--blue-soft); color: var(--blue); }
    .pw-field { margin-bottom: 8px; }
    .pw-field label { display: block; font-size: 10px; font-weight: 700; color: var(--grey); text-transform: uppercase; margin-bottom: 3px; }
    .pw-field input, .pw-field select { width: 100%; height: 30px; border: 1px solid var(--border); border-radius: 4px; padding: 0 6px; font-size: 12px; }
    .booker-marker { display: flex; flex-direction: column; align-items: center; }
    .bm-circle { width: 30px; height: 30px; border-radius: 50%; color: #fff; font-weight: 800; font-size: 11px; display: flex; align-items: center; justify-content: center; border: 2px solid #fff; box-shadow: 0 1px 4px rgba(0,0,0,.35); }
    .bm-label { background: rgba(11,22,35,.88); color: #fff; font-size: 10px; font-weight: 600; padding: 1px 4px; border-radius: 3px; margin-top: 2px; white-space: nowrap; }
    .bat-low { color: #fca5a5; }
</style>

<div class="pw-track-wrap">
    <div class="pw-track-bar">
        <div>
            <div class="pw-track-title">Live Order Booker Tracking</div>
            <div class="pw-track-sub">{{ $distributor?->name ?? 'All Distributors' }} · Auto-refresh 30s</div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <select id="booker_id" title="Filter by Booker">
                <option value="">All Bookers</option>
                @foreach($bookers as $b)
                    <option value="{{ $b->id }}">{{ $b->name }}</option>
                @endforeach
            </select>
            <input type="date" id="track_date" value="{{ now()->toDateString() }}">
            <button class="pw-btn-primary" type="button" onclick="loadTracking(true)">Refresh</button>
            <a href="{{ url('/distributor-portal/live-tracking/monthly-report') }}" class="btn btn-sm btn-outline-secondary" style="height:32px;display:inline-flex;align-items:center;">Monthly Report</a>
        </div>
    </div>

    <div class="pw-kpi-strip">
        <div class="pw-kpi" onclick="filterByStatus('')"><div class="pw-kpi-label">On Duty</div><div class="pw-kpi-val" id="s-duty">0</div></div>
        <div class="pw-kpi" onclick="filterByStatus('live')"><div class="pw-kpi-label">Live (&le;2m)</div><div class="pw-kpi-val" style="color:var(--green)" id="s-live">0</div></div>
        <div class="pw-kpi" onclick="filterByStatus('delayed')"><div class="pw-kpi-label">Delayed</div><div class="pw-kpi-val" style="color:var(--amber)" id="s-delayed">0</div></div>
        <div class="pw-kpi" onclick="filterByStatus('offline')"><div class="pw-kpi-label">Offline</div><div class="pw-kpi-val" style="color:var(--grey)" id="s-offline">0</div></div>
        <div class="pw-kpi"><div class="pw-kpi-label">Visits</div><div class="pw-kpi-val" id="s-visits">0</div></div>
        <div class="pw-kpi"><div class="pw-kpi-label">Orders</div><div class="pw-kpi-val" style="color:var(--green)" id="s-ordered">0</div></div>
        <div class="pw-kpi"><div class="pw-kpi-label">Distance</div><div class="pw-kpi-val" id="s-dist">0 km</div></div>
        <div class="pw-kpi"><div class="pw-kpi-label">Gaps / Stops</div><div class="pw-kpi-val" id="s-gaps">0 / 0</div></div>
    </div>

    <div class="pw-track-main">
        <aside class="pw-panel" id="left-panel">
            <div class="pw-panel-tabs">
                <button class="pw-panel-tab active" onclick="switchTab('bookers', this)">Bookers</button>
                <button class="pw-panel-tab" onclick="switchTab('customers', this)">Customers</button>
                <button class="pw-panel-tab" onclick="switchTab('filters', this)">Filters</button>
            </div>
            <div class="pw-panel-body" id="tab-bookers">
                <div style="color:var(--grey);text-align:center;padding:20px;">Loading bookers...</div>
            </div>
            <div class="pw-panel-body" id="tab-customers" style="display:none;">
                <div class="pw-field">
                    <input type="text" id="cust-search" placeholder="Search shop or area..." oninput="renderCustomersList()">
                </div>
                <div id="customers-list"></div>
            </div>
            <div class="pw-panel-body" id="tab-filters" style="display:none;">
                <div class="pw-field">
                    <label>Colour Customers By</label>
                    <select id="colour-by" onchange="renderMap()">
                        <option value="visit_status">Visit Status</option>
                        <option value="route">Route Day</option>
                        <option value="balance">Balance Tier</option>
                    </select>
                </div>
                <div class="pw-field">
                    <label>Route / Area Search</label>
                    <input type="text" id="route-filter" placeholder="e.g. monday, Main Bazaar" oninput="renderMap(); renderCustomersList();">
                </div>
                <div class="pw-field">
                    <label><input type="checkbox" id="chk-customers" checked onchange="renderMap()" style="width:auto;height:auto;"> Show Customers</label>
                </div>
                <div class="pw-field">
                    <label><input type="checkbox" id="chk-routes" checked onchange="renderMap()" style="width:auto;height:auto;"> Show Routes &amp; Gaps</label>
                </div>
                <div class="pw-field">
                    <label><input type="checkbox" id="chk-stops" checked onchange="renderMap()" style="width:auto;height:auto;"> Show Red/Green Stops</label>
                </div>
            </div>
        </aside>

        <div class="pw-map-wrap">
            <div class="pw-map-toolbar">
                <button class="pw-btn-light" type="button" onclick="togglePanel()">&#9776; Panel</button>
                <button class="pw-btn-light" id="btn-follow" type="button" onclick="toggleFollow()">Follow: Off</button>
                <button class="pw-btn-light" type="button" onclick="fitAll()">Fit All</button>
                <button class="pw-btn-light" id="btn-play" type="button" onclick="togglePlayback()">&#9654; Play Route</button>
                <select id="play-speed" class="pw-btn-light" style="padding:0 4px;">
                    <option value="1">1x</option>
                    <option value="2">2x</option>
                    <option value="5">5x</option>
                </select>
            </div>
            <div id="map"></div>
            <div class="pw-legend">
                <div style="font-weight:700;margin-bottom:4px;">Legend</div>
                <div class="pw-legend-row"><span><span class="pw-dot" style="background:#059669"></span> Live / Order</span><span id="leg-order">0</span></div>
                <div class="pw-legend-row"><span><span class="pw-dot" style="background:#0F766E"></span> Visited</span><span id="leg-visited">0</span></div>
                <div class="pw-legend-row"><span><span class="pw-dot" style="background:#D97706"></span> Delayed / No Order</span><span id="leg-noorder">0</span></div>
                <div class="pw-legend-row"><span><span class="pw-dot" style="background:#64748B"></span> Pending / Offline</span><span id="leg-pending">0</span></div>
                <div class="pw-legend-row"><span><span class="pw-dot" style="background:#DC2626"></span> Non-customer Stop</span><span id="leg-redstop">0</span></div>
                <div class="pw-legend-row"><span><span style="display:inline-block;width:12px;border-top:2px dashed #DC2626"></span> GPS Gap (&gt;5m)</span><span id="leg-gaps">0</span></div>
            </div>
        </div>
    </div>

    <!-- Clickable Day Timeline (Stops & GPS Gaps linked to map) -->
    <div style="border-top:1px solid var(--border);background:var(--surface);padding:8px 12px;">
        <div class="d-flex align-items-center justify-content-between mb-1">
            <strong style="font-size:12px;">Day Timeline (Stops &amp; GPS Gaps)</strong>
            <span id="tl-count" style="font-size:11px;color:var(--grey);">0 events</span>
        </div>
        <div id="day-timeline" style="display:flex;gap:6px;overflow-x:auto;padding-bottom:4px;"></div>
    </div>
</div>
@endsection

@section('scripts')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
<script>
const map = L.map('map').setView([24.8607, 67.0011], 12);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);

const routeLayer = L.layerGroup().addTo(map);
const stopLayer = L.layerGroup().addTo(map);
const bookerLayer = L.layerGroup().addTo(map);
const customerCluster = L.markerClusterGroup({ maxClusterRadius: 45 }).addTo(map);

let lastData = null;
let selectedBookerId = null;
let statusFilter = '';
let followSelected = false;
let hasFittedOnce = false;
let playTimer = null;
let playMarker = null;
let playIdx = 0;

function togglePanel() { document.getElementById('left-panel').classList.toggle('collapsed'); setTimeout(() => map.invalidateSize(), 180); }
function toggleFollow() {
    followSelected = !followSelected;
    const btn = document.getElementById('btn-follow');
    btn.textContent = followSelected ? 'Follow: On' : 'Follow: Off';
    btn.classList.toggle('on', followSelected);
}
function switchTab(tab, el) {
    document.querySelectorAll('.pw-panel-tab').forEach(b => b.classList.remove('active'));
    el.classList.add('active');
    ['bookers', 'customers', 'filters'].forEach(t => {
        document.getElementById('tab-' + t).style.display = (t === tab) ? 'block' : 'none';
    });
}
function filterByStatus(st) { statusFilter = st; renderBookersList(); }
function statusColor(st) {
    if (st === 'live') return '#059669';
    if (st === 'delayed') return '#D97706';
    return '#64748B';
}
function initials(name) {
    return (name || 'B').split(' ').map(w => w[0]).join('').substring(0, 2).toUpperCase();
}

async function loadTracking(manualFit = false) {
    const q = new URLSearchParams({
        date: document.getElementById('track_date').value,
        booker_user_id: document.getElementById('booker_id').value,
    });
    const res = await fetch(`/distributor-portal/live-tracking/data?${q}`, { headers: { 'Accept': 'application/json' } });
    if (!res.ok) return;
    lastData = await res.json();

    const bs = lastData.booker_statuses || [];
    document.getElementById('s-duty').textContent = bs.length;
    document.getElementById('s-live').textContent = bs.filter(b => b.status === 'live').length;
    document.getElementById('s-delayed').textContent = bs.filter(b => b.status === 'delayed').length;
    document.getElementById('s-offline').textContent = bs.filter(b => b.status === 'offline').length;
    document.getElementById('s-visits').textContent = lastData.summary.visits || 0;
    document.getElementById('s-ordered').textContent = lastData.summary.ordered || 0;
    document.getElementById('s-dist').textContent = (lastData.summary.distance_km || 0) + ' km';
    document.getElementById('s-gaps').textContent = `${lastData.summary.gaps || 0} / ${lastData.summary.stops || 0}`;

    document.getElementById('leg-order').textContent = lastData.summary.ordered || 0;
    document.getElementById('leg-noorder').textContent = lastData.summary.no_order || 0;
    document.getElementById('leg-visited').textContent = lastData.summary.customer_stops || 0;
    document.getElementById('leg-redstop').textContent = lastData.summary.non_customer_stops || 0;
    document.getElementById('leg-gaps').textContent = lastData.summary.gaps || 0;
    document.getElementById('leg-pending').textContent = Math.max(0, (lastData.shops || []).length - (lastData.summary.visits || 0));

    renderBookersList();
    renderCustomersList();
    renderTimeline();
    renderMap();

    if (manualFit || !hasFittedOnce) {
        fitAll();
        hasFittedOnce = true;
    } else if (followSelected && selectedBookerId) {
        const b = bs.find(x => x.booker_user_id === selectedBookerId);
        if (b && b.last_lat && b.last_lng) map.panTo([b.last_lat, b.last_lng]);
    }
}

function renderBookersList() {
    if (!lastData) return;
    const container = document.getElementById('tab-bookers');
    let list = lastData.booker_statuses || [];
    if (statusFilter) list = list.filter(b => b.status === statusFilter);
    if (!list.length) {
        container.innerHTML = '<div style="color:var(--grey);text-align:center;padding:20px;">No bookers match filter.</div>';
        return;
    }
    container.innerHTML = list.map(b => {
        const bat = b.battery !== null && b.battery !== undefined ? `${b.battery}%${b.is_charging ? ' ⚡' : ''}` : '--';
        const batColor = (b.battery !== null && b.battery < 20) ? 'var(--red)' : 'var(--grey)';
        return `<div class="pw-item ${selectedBookerId === b.booker_user_id ? 'selected' : ''}" onclick="selectBooker(${b.booker_user_id})">
            <div class="pw-row-between">
                <span class="pw-item-title">${b.booker_name}</span>
                <span class="pw-chip chip-${b.status}">${b.status}</span>
            </div>
            <div class="pw-row-between" style="margin-top:3px;">
                <span class="pw-item-sub">Updated: ${b.last_updated_at || '--'}</span>
                <span style="font-size:11px;font-weight:700;color:${batColor}">${bat}</span>
            </div>
        </div>`;
    }).join('');
}

function renderCustomersList() {
    if (!lastData) return;
    const q = (document.getElementById('cust-search')?.value || '').toLowerCase();
    const rq = (document.getElementById('route-filter')?.value || '').toLowerCase();
    const shops = (lastData.shops || []).filter(s => {
        if (q && !(s.shop_name || '').toLowerCase().includes(q) && !(s.area || '').toLowerCase().includes(q)) return false;
        if (rq && !(s.route_day || '').toLowerCase().includes(rq) && !(s.area || '').toLowerCase().includes(rq)) return false;
        return true;
    });
    const el = document.getElementById('customers-list');
    el.innerHTML = shops.slice(0, 120).map(s => {
        const tag = s.is_new ? 'new' : (s.visit_tag || 'pending');
        const extra = tag === 'order' ? ` · Rs. ${Number(s.order_amount || 0).toLocaleString()}` : (tag === 'no_order' && s.no_order_reason ? ` · ${s.no_order_reason}` : '');
        return `<div class="pw-item" onclick="map.setView([${s.latitude}, ${s.longitude}], 17)">
            <div class="pw-row-between">
                <span class="pw-item-title">${s.shop_name}</span>
                <span class="pw-chip chip-${tag}">${tag.replace('_', ' ')}</span>
            </div>
            <div class="pw-item-sub">${s.area || ''} · Bal Rs. ${Number(s.current_balance || 0).toLocaleString()}${extra}</div>
        </div>`;
    }).join('') || '<div style="color:var(--grey);text-align:center;padding:16px;">No shops found.</div>';
}

function renderTimeline() {
    const el = document.getElementById('day-timeline');
    const cnt = document.getElementById('tl-count');
    if (!el || !lastData) return;
    const events = [];
    (lastData.stops || []).forEach((st, idx) => {
        events.push({
            kind: st.marker_color === 'green' ? 'order' : 'missed',
            badge: st.marker_color === 'green' ? `STOP #${idx + 1} · SHOP` : `STOP #${idx + 1} · EXTRA`,
            title: st.shop_name || 'Non-customer Stop',
            time: `${st.start_time} → ${st.end_time} (${st.duration_minutes} min)`,
            lat: st.latitude, lng: st.longitude,
            color: st.marker_color === 'green' ? '#059669' : '#DC2626',
        });
    });
    (lastData.gaps || []).forEach((g, idx) => {
        events.push({
            kind: 'no_order',
            badge: `GPS GAP #${idx + 1}`,
            title: `${g.duration_minutes} min signal gap`,
            time: `${g.from_time} → ${g.to_time}`,
            lat: g.from_lat, lng: g.from_lng,
            color: '#D97706',
        });
    });
    cnt.textContent = `${events.length} event${events.length === 1 ? '' : 's'}`;
    if (!events.length) {
        el.innerHTML = '<span style="font-size:11px;color:var(--grey);">No stops or GPS gaps recorded for this filter.</span>';
        return;
    }
    el.innerHTML = events.map(ev => `<div onclick="map.setView([${ev.lat}, ${ev.lng}], 16)" style="flex:0 0 210px;border:1px solid var(--border);border-left:3px solid ${ev.color};border-radius:4px;padding:6px 8px;cursor:pointer;background:var(--page);">
        <div style="font-size:9px;font-weight:800;color:${ev.color};text-transform:uppercase;">${ev.badge}</div>
        <div style="font-size:12px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${ev.title}</div>
        <div style="font-size:10px;color:var(--grey);font-variant-numeric:tabular-nums;">${ev.time}</div>
    </div>`).join('');
}

function selectBooker(id) {
    selectedBookerId = id;
    renderBookersList();
    const b = (lastData.booker_statuses || []).find(x => x.booker_user_id === id);
    if (b && b.last_lat && b.last_lng) map.setView([b.last_lat, b.last_lng], 15);
}

function renderMap() {
    if (!lastData) return;
    routeLayer.clearLayers();
    stopLayer.clearLayers();
    bookerLayer.clearLayers();
    customerCluster.clearLayers();

    const showRoutes = document.getElementById('chk-routes').checked;
    const showStops = document.getElementById('chk-stops').checked;
    const showCustomers = document.getElementById('chk-customers').checked;
    const colourBy = document.getElementById('colour-by').value;
    const rq = (document.getElementById('route-filter').value || '').toLowerCase();

    if (showRoutes && (lastData.points || []).length > 1) {
        const byBooker = {};
        lastData.points.forEach(p => { (byBooker[p.booker_user_id] ||= []).push(p); });
        Object.values(byBooker).forEach(pts => {
            if (pts.length < 2) return;
            // Draw segment by segment; skip drawing solid line across large jumps (>5 km)
            for (let i = 1; i < pts.length; i++) {
                const a = pts[i - 1], b = pts[i];
                const dLat = (b.latitude - a.latitude) * 111;
                const dLng = (b.longitude - a.longitude) * 100;
                const approxKm = Math.sqrt(dLat * dLat + dLng * dLng);
                if (approxKm > 5) continue;

                L.polyline([[a.latitude, a.longitude], [b.latitude, b.longitude]], {
                    color: '#0F766E', weight: 4, opacity: 0.9, lineCap: 'round', lineJoin: 'round'
                }).addTo(routeLayer);

                // Direction arrow chevron at midpoint for visible segments
                if (approxKm > 0.08) {
                    const midLat = (a.latitude + b.latitude) / 2;
                    const midLng = (a.longitude + b.longitude) / 2;
                    const angle = Math.atan2(b.longitude - a.longitude, b.latitude - a.latitude) * 180 / Math.PI;
                    const arrowIcon = L.divIcon({
                        className: '',
                        html: `<div style="transform:rotate(${angle}deg);color:#ffffff;font-size:12px;font-weight:900;text-shadow:0 0 2px #0F766E;line-height:1;">&#9650;</div>`,
                        iconSize: [12, 12],
                        iconAnchor: [6, 6]
                    });
                    L.marker([midLat, midLng], { icon: arrowIcon, interactive: false }).addTo(routeLayer);
                }
            }
        });
        (lastData.gaps || []).forEach(g => {
            L.polyline([[g.from_lat, g.from_lng], [g.to_lat, g.to_lng]], { color: '#DC2626', weight: 2.5, dashArray: '6,6' })
                .bindPopup(`<b>GPS Gap (${g.duration_minutes} min)</b><br>${g.from_time} &rarr; ${g.to_time}`)
                .addTo(routeLayer);
        });
    }

    if (showStops) {
        (lastData.stops || []).forEach((st, idx) => {
            const bg = st.marker_color === 'green' ? '#059669' : '#DC2626';
            const stopIcon = L.divIcon({
                className: '',
                html: `<div style="display:flex;flex-direction:column;align-items:center;">
                    <div style="width:24px;height:24px;border-radius:5px;background:${bg};color:#fff;font-weight:800;font-size:12px;display:flex;align-items:center;justify-content:center;border:2px solid #fff;box-shadow:0 2px 5px rgba(0,0,0,.35);">${idx + 1}</div>
                    <div style="width:0;height:0;border-left:5px solid transparent;border-right:5px solid transparent;border-top:5px solid ${bg};margin-top:-1px;"></div>
                </div>`,
                iconSize: [24, 30],
                iconAnchor: [12, 29]
            });
            L.marker([st.latitude, st.longitude], { icon: stopIcon })
                .bindPopup(`<b>#${idx + 1} ${st.shop_name || 'Non-customer Extra Stop'}</b><br>Duration: <b>${st.duration_minutes} min</b><br>${st.start_time} &rarr; ${st.end_time}`)
                .addTo(stopLayer);
        });
    }

    (lastData.booker_statuses || []).forEach(b => {
        if (!b.last_lat || !b.last_lng) return;
        const col = statusColor(b.status);
        const bat = b.battery !== null && b.battery !== undefined ? `${b.battery}%${b.is_charging ? ' ⚡' : ''}` : '';
        const lowCls = (b.battery !== null && b.battery < 20) ? 'bat-low' : '';
        const icon = L.divIcon({
            className: '',
            html: `<div class="booker-marker">
                <div class="bm-circle" style="background:${col}">${initials(b.booker_name)}</div>
                <div class="bm-label">${b.booker_name} ${bat ? `<span class="${lowCls}">${bat}</span>` : ''}</div>
            </div>`,
            iconSize: [80, 46],
            iconAnchor: [40, 15],
        });
        L.marker([b.last_lat, b.last_lng], { icon })
            .bindPopup(`<b>${b.booker_name}</b> (${b.status.toUpperCase()})<br>Speed: ${b.speed || 0} km/h · Battery: ${bat || '--'}<br>Last seen: ${b.last_updated_at || '--'}<br><button class="pw-btn-primary" style="margin-top:6px;height:26px;font-size:11px" onclick="document.getElementById('booker_id').value='${b.booker_user_id}';loadTracking(true)">View Today's Route</button>`)
            .addTo(bookerLayer);
    });

    if (showCustomers) {
        (lastData.shops || []).forEach(s => {
            if (rq && !(s.route_day || '').toLowerCase().includes(rq) && !(s.area || '').toLowerCase().includes(rq)) return;
            let color = '#64748B';
            if (colourBy === 'visit_status') {
                const tagColors = { order:'#059669', visited:'#0F766E', no_order:'#D97706', missed:'#334155', new:'#2563EB', pending:'#64748B' };
                color = tagColors[s.is_new ? 'new' : (s.visit_tag || 'pending')] || '#64748B';
            } else if (colourBy === 'balance') {
                color = s.current_balance > 50000 ? '#DC2626' : (s.current_balance > 10000 ? '#D97706' : '#059669');
            } else if (colourBy === 'route') {
                const palette = { monday:'#0F766E', tuesday:'#2563EB', wednesday:'#D97706', thursday:'#059669', friday:'#7C3AED', saturday:'#DC2626' };
                color = palette[(s.route_day || '').toLowerCase()] || '#64748B';
            }
            const m = L.circleMarker([s.latitude, s.longitude], { radius: 6, color: '#fff', weight: 1.5, fillColor: color, fillOpacity: 0.9 })
                .bindPopup(`<b>${s.shop_name}</b><br>Owner: ${s.owner_name || '--'}<br>Area: ${s.area || '--'} · Route: ${s.route_day || '--'}<br>Balance: Rs. ${Number(s.current_balance || 0).toLocaleString()}`);
            customerCluster.addLayer(m);
        });
    }
}

function fitAll() {
    const pts = [];
    if (lastData) {
        (lastData.booker_statuses || []).forEach(b => { if (b.last_lat && b.last_lng) pts.push([b.last_lat, b.last_lng]); });
        (lastData.shops || []).slice(0, 100).forEach(s => pts.push([s.latitude, s.longitude]));
    }
    if (pts.length) map.fitBounds(pts, { padding: [30, 30], maxZoom: 15 });
}

function togglePlayback() {
    if (playTimer) {
        clearInterval(playTimer);
        playTimer = null;
        document.getElementById('btn-play').innerHTML = '&#9654; Play Route';
        return;
    }
    const pts = (lastData?.points || []);
    if (!pts.length) return;
    const speed = Number(document.getElementById('play-speed').value || 1);
    playIdx = 0;
    document.getElementById('btn-play').innerHTML = '&#9724; Stop';
    if (playMarker) map.removeLayer(playMarker);
    playMarker = L.circleMarker([pts[0].latitude, pts[0].longitude], { radius: 9, color: '#fff', weight: 2, fillColor: '#2563EB', fillOpacity: 1 }).addTo(map);
    playTimer = setInterval(() => {
        if (playIdx >= pts.length) { togglePlayback(); return; }
        const p = pts[playIdx++];
        playMarker.setLatLng([p.latitude, p.longitude]);
        playMarker.bindTooltip(`${p.booker_name} · ${p.recorded_at}`, { direction: 'top' }).openTooltip();
        if (followSelected) map.panTo([p.latitude, p.longitude]);
    }, Math.max(120, Math.floor(800 / speed)));
}

const urlParams = new URLSearchParams(window.location.search);
if (urlParams.get('booker_user_id')) {
    document.getElementById('booker_id').value = urlParams.get('booker_user_id');
}
if (urlParams.get('date')) {
    document.getElementById('track_date').value = urlParams.get('date');
}
document.getElementById('booker_id').addEventListener('change', () => loadTracking(true));
document.getElementById('track_date').addEventListener('change', () => loadTracking(true));
loadTracking(true);
setInterval(() => loadTracking(false), 30000);
</script>
@endsection
