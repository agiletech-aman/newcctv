@extends('admin.admin_master')
@section('admin')

@php
    $dur = function ($m) {
        $m = (int) $m;
        $d = intdiv($m, 1440); $h = intdiv($m % 1440, 60); $mm = $m % 60;
        return ($d ? "{$d}d " : '') . ($d || $h ? "{$h}h " : '') . "{$mm}m";
    };
    $fmt = fn($v) => $v ? \Carbon\Carbon::parse($v)->format('d M Y, H:i') : '-';
@endphp

<div class="page-content">
    <div class="container-fluid">

        <div class="row">
            <div class="col-12">
                <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                    <h4 class="mb-sm-0">NVR Recording Report</h4>
                    <div class="d-flex align-items-center gap-2">
                        <small class="text-muted" id="syncLastInfo"></small>
                        <a href="{{ route('reports.recording.export', request()->except('page', 'per_page')) }}"
                           class="btn btn-info btn-sm" title="Excel: NVR summary, camera details and gaps (current filters)">
                            <i class="fas fa-file-excel"></i> Export
                        </a>
                        <button type="button" class="btn btn-success btn-sm" id="resyncAll">
                            <i class="fas fa-sync-alt"></i> Resync All
                        </button>
                        <button type="button" class="btn btn-danger btn-sm sync-stop" id="stopAll" style="display:none;">
                            <i class="fas fa-stop"></i> Stop Sync
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Summary cards --}}
        <div class="row mb-3">
            @foreach ([
                ['NVRs', $totals->nvrs, 'bg-primary'],
                ['Cameras', $totals->cams, 'bg-secondary'],
                ['Recording Checked', $totals->checked, 'bg-info'],
                ['Recording OK', $totals->ok, 'bg-success'],
                ['No Recording', $totals->no_rec, 'bg-dark'],
                ['Error', $totals->err, 'bg-danger'],
            ] as [$label, $value, $bg])
            <div class="col-md-2 col-sm-4 col-6 mb-2">
                <div class="card text-white {{ $bg }} text-center mb-0">
                    <div class="card-body p-2">
                        <h4 class="mb-0 text-white">{{ number_format($value) }}</h4>
                        <small>{{ $label }}</small>
                    </div>
                </div>
            </div>
            @endforeach
        </div>

        <div class="card">
            <div class="card-body">

                {{-- Filters --}}
                <form method="GET" action="{{ route('reports.recording') }}" class="row g-2 align-items-end mb-3">
                    <div class="col-md-2">
                        <label class="form-label mb-0 small">Region</label>
                        <select name="region" class="form-select form-select-sm">
                            <option value="">All Regions</option>
                            @foreach ($regions as $r)
                                <option value="{{ $r }}" @selected(($filters['region'] ?? '') === $r)>{{ $r }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-0 small">Warehouse</label>
                        <input type="text" name="warehouse" value="{{ $filters['warehouse'] ?? '' }}"
                               class="form-control form-control-sm" placeholder="Search warehouse">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label mb-0 small">Type</label>
                        <select name="type" class="form-select form-select-sm">
                            <option value="">All</option>
                            <option value="NVR" @selected(($filters['type'] ?? '') === 'NVR')>NVR</option>
                            <option value="DVR" @selected(($filters['type'] ?? '') === 'DVR')>DVR</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label mb-0 small">Status</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="">All</option>
                            @foreach (['ok' => 'All OK (no gaps)', 'gaps' => 'Has Gaps', 'no_recording' => 'Has No-Recording Camera', 'error' => 'Has Error', 'pending' => 'Not Checked Yet'] as $k => $v)
                                <option value="{{ $k }}" @selected(($filters['status'] ?? '') === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label mb-0 small">Min Days ≥</label>
                        <input type="number" min="0" name="min_days" value="{{ $filters['min_days'] ?? '' }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label mb-0 small">Min Days ≤</label>
                        <input type="number" min="0" name="max_days" value="{{ $filters['max_days'] ?? '' }}" class="form-control form-control-sm">
                    </div>
                    <input type="hidden" name="per_page" value="{{ $filters['per_page'] ?? 50 }}">
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> Filter</button>
                        <a href="{{ route('reports.recording') }}" class="btn btn-light btn-sm">Reset</a>
                    </div>
                </form>

                <div class="d-flex align-items-center mb-2">
                    <label class="d-flex align-items-center gap-1 mb-0 small">
                        Show
                        <select id="perPage" class="form-select form-select-sm" style="width:auto;">
                            @foreach ([10, 25, 50, 100, 200] as $n)
                                <option value="{{ $n }}" @selected((int) ($filters['per_page'] ?? 50) === $n)>{{ $n }}</option>
                            @endforeach
                        </select>
                        entries
                    </label>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover table-sm align-middle mb-2">
                        <thead class="table-light">
                            <tr>
                                <th>Sl</th>
                                <th>Region</th>
                                <th>Warehouse</th>
                                <th>Type</th>
                                <th>IP</th>
                                <th class="text-center">Cameras</th>
                                <th class="text-center">Rec. Status</th>
                                <th>Oldest Recording</th>
                                <th>Latest Recording</th>
                                <th class="text-center">Days (min–max)</th>
                                <th class="text-center">Gaps</th>
                                <th>Gap Time</th>
                                <th>Last Checked</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($nvrs as $i => $n)
                            @php
                                $checked = (int) $n->checked;
                                $rowClass = !$checked ? 'table-secondary' : ((int) $n->err > 0 ? 'table-danger' : ((int) $n->gaps > 0 || (int) $n->no_rec > 0 ? 'table-warning' : ''));
                            @endphp
                            <tr class="{{ $rowClass }}" data-nvr="{{ $n->id }}">
                                <td>{{ $nvrs->firstItem() + $i }}</td>
                                <td>{{ $n->ro_name }}</td>
                                <td>{{ $n->wh_name }}</td>
                                <td>{{ strtoupper($n->nvr_dvr) }}</td>
                                <td><small>{{ $n->static_ip }}:{{ $n->http_port ?: $n->port }}</small></td>
                                <td class="text-center">{{ (int) $n->cams }}</td>
                                <td class="text-center">
                                    @if (!$checked)
                                        <span class="badge bg-secondary">Not checked</span>
                                    @else
                                        <span class="badge bg-success" title="Recording OK">✔ {{ (int) $n->ok }}</span>
                                        @if ($n->no_rec > 0)<span class="badge bg-dark" title="No recording">✘ {{ (int) $n->no_rec }}</span>@endif
                                        @if ($n->err > 0)<span class="badge bg-danger" title="Error">! {{ (int) $n->err }}</span>@endif
                                        @if ($checked < (int) $n->cams)<span class="badge bg-light text-dark" title="Not checked yet">… {{ $n->cams - $checked }}</span>@endif
                                    @endif
                                </td>
                                <td><small>{{ $fmt($n->oldest) }}</small></td>
                                <td><small>{{ $fmt($n->latest) }}</small></td>
                                <td class="text-center">
                                    @if ($n->min_days !== null)
                                        {{ $n->min_days }}{{ $n->max_days != $n->min_days ? '–' . $n->max_days : '' }}
                                    @else - @endif
                                </td>
                                <td class="text-center">{{ $checked ? (int) $n->gaps : '-' }}</td>
                                <td><small>{{ $n->gap_minutes ? $dur($n->gap_minutes) : '-' }}</small></td>
                                <td><small>{{ $n->last_checked ? \Carbon\Carbon::parse($n->last_checked)->diffForHumans() : 'Never' }}</small></td>
                                <td class="text-nowrap">
                                    <button type="button" class="btn btn-warning btn-sm resync-nvr"
                                            data-id="{{ $n->id }}" data-name="{{ $n->wh_name }}" title="Resync this NVR">
                                        <i class="fas fa-sync-alt"></i>
                                    </button>
                                    <button type="button" class="btn btn-primary btn-sm view-recording"
                                            data-id="{{ $n->id }}" data-name="{{ $n->wh_name }} ({{ $n->ro_name }})" title="Camera recording">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="14" class="text-center text-muted py-4">No NVR matches these filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center flex-wrap">
                    <small class="text-muted">
                        Showing {{ $nvrs->firstItem() ?? 0 }}–{{ $nvrs->lastItem() ?? 0 }} of {{ $nvrs->total() }} NVRs
                    </small>
                    {{ $nvrs->links('pagination::bootstrap-5') }}
                </div>
            </div>
        </div>

    </div>
</div>

{{-- Live sync status (bottom-right corner) --}}
<div id="syncWidget" class="card shadow-lg border-0" style="display:none; position:fixed; right:20px; bottom:20px; z-index:1060; width:320px;">
    <div class="card-body p-3">
        <div class="d-flex align-items-center mb-2">
            <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
            <strong class="me-auto" id="syncTitle">Syncing cameras…</strong>
        </div>

        <div class="d-flex justify-content-between small"><span>This run</span><strong class="text-primary" id="syncPercent">0%</strong></div>
        <div class="progress mb-1" style="height:8px;">
            <div class="progress-bar progress-bar-striped progress-bar-animated" id="syncBar" style="width:0%"></div>
        </div>
        <div class="small text-muted text-truncate" id="syncCurrent"></div>
        <div class="small text-muted mb-2" id="syncCounts"></div>

        <div class="d-flex justify-content-between small"><span>Overall data collected</span><strong class="text-success" id="overallPercent">0%</strong></div>
        <div class="progress mb-1" style="height:8px;">
            <div class="progress-bar bg-success" id="overallBar" style="width:0%"></div>
        </div>
        <div class="small text-muted" id="overallCounts"></div>
        <div class="text-end mt-2">
            <button type="button" class="btn btn-outline-danger btn-sm sync-stop" id="stopWidget">
                <i class="fas fa-stop"></i> Stop
            </button>
        </div>
    </div>
</div>

<div class="position-fixed top-0 end-0 p-3" style="z-index:1070;">
    <div id="syncToast" class="toast align-items-center text-white border-0" role="alert">
        <div class="d-flex">
            <div class="toast-body" id="syncToastBody"></div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

{{-- Camera recording modal --}}
<div class="modal fade" id="recordingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-video me-2"></i>Recording — <span id="recNvrName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="recLoader" class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x"></i></div>
                <div id="recError" class="alert alert-danger" style="display:none;"></div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0" id="recTable" style="display:none;">
                        <thead class="table-light">
                            <tr>
                                <th>CH</th><th>Camera</th><th>IP</th><th>Online</th>
                                <th>Rec. From</th><th>Rec. To</th><th>Days</th><th>Recorded</th>
                                <th>Gaps</th><th>Gap Time</th><th>Checked</th>
                            </tr>
                        </thead>
                        <tbody id="recBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const esc = v => $('<div>').text(v ?? '').html();
    const dt  = v => v ? esc(String(v).substring(0, 16)) : '-';
    const dur = m => {
        m = Math.round(+m || 0);
        const d = Math.floor(m / 1440), h = Math.floor(m % 1440 / 60), mm = m % 60;
        return (d ? d + 'd ' : '') + (d || h ? h + 'h ' : '') + mm + 'm';
    };

    function render(list) {
        const rows = list.map((c, i) => {
            const online = Number(c.online) === 1
                ? '<span class="badge bg-success">Online</span>' : '<span class="badge bg-danger">Offline</span>';

            let note = '';
            if (c.rec_status === 'error') note = `<span class="badge bg-danger" title="${esc(c.rec_error)}">Error</span>`;
            else if (c.rec_status === 'no_recording') note = '<span class="badge bg-dark">No Recording</span>';
            else if (!c.rec_status) note = '<span class="text-muted small">Not checked</span>';

            const gapBtn = c.rec_gap_count > 0
                ? `<a href="#" class="badge bg-warning text-dark rec-gap-toggle" data-i="${i}">${c.rec_gap_count} ▾</a>`
                : (c.rec_status === 'ok' ? '<span class="badge bg-success">0</span>' : '-');

            const gaps = (c.rec_gaps || []).map((g, n) =>
                `<tr><td>${n + 1}</td><td>${esc(g.start)}</td><td>${esc(g.end)}</td><td>${dur(g.minutes)}</td></tr>`).join('');

            return `<tr>
                <td>${esc(c.channel_no)}</td>
                <td>${esc(c.camera_name) || '-'}</td>
                <td>${esc(c.device_ip) || '-'}</td>
                <td>${online}</td>
                ${note ? `<td colspan="2">${note}</td>` : `<td>${dt(c.rec_from)}</td><td>${dt(c.rec_to)}</td>`}
                <td>${c.rec_days || 0}</td>
                <td>${dur(c.rec_minutes)}</td>
                <td>${gapBtn}</td>
                <td>${c.rec_gap_minutes ? dur(c.rec_gap_minutes) : '-'}</td>
                <td><small>${dt(c.rec_checked_at)}</small></td>
            </tr>` + (gaps ? `<tr class="rec-gaps-${i}" style="display:none;"><td></td><td colspan="10">
                <table class="table table-sm table-bordered mb-0">
                    <thead><tr><th>#</th><th>Gap Start</th><th>Gap End</th><th>Duration</th></tr></thead>
                    <tbody>${gaps}</tbody>
                </table></td></tr>` : '');
        }).join('');

        $('#recBody').html(rows || '<tr><td colspan="11" class="text-center text-muted">No cameras found.</td></tr>');
        $('#recTable').show();
    }

    $(document).on('click', '.view-recording', function () {
        $('#recNvrName').text($(this).data('name'));
        $('#recLoader').show(); $('#recTable, #recError').hide(); $('#recBody').empty();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('recordingModal')).show();

        $.getJSON("{{ route('live_stream.camera.details') }}", { live_stream_id: $(this).data('id') })
            .done(res => render(res.data || []))
            .fail(xhr => $('#recError').text(xhr.responseJSON?.message || 'Unable to load camera details.').show())
            .always(() => $('#recLoader').hide());
    });

    $(document).on('click', '.rec-gap-toggle', function (e) {
        e.preventDefault();
        $('.rec-gaps-' + $(this).data('i')).toggle();
    });

    // ── Show N entries ──
    $('#perPage').on('change', function () {
        const url = new URL(window.location.href);
        url.searchParams.set('per_page', this.value);
        url.searchParams.delete('page');
        window.location.href = url.toString();
    });

    // ── Live sync status ──
    const STATUS_URL = "{{ route('reports.recording.status') }}";
    const RESYNC_URL = "{{ route('reports.recording.resync') }}";
    const STOP_URL   = "{{ route('reports.recording.stop') }}";
    const CSRF       = "{{ csrf_token() }}";
    const pageIds    = $('tr[data-nvr]').map((_, el) => $(el).data('nvr')).get();
    let wasRunning   = false;
    let rowRunning   = {};

    function toast(msg, ok = true) {
        $('#syncToast').removeClass('bg-success bg-danger').addClass(ok ? 'bg-success' : 'bg-danger');
        $('#syncToastBody').text(msg);
        bootstrap.Toast.getOrCreateInstance(document.getElementById('syncToast'), { delay: 4000 }).show();
    }

    function renderAll(p) {
        const busy = !!(p.running || p.busy);
        $('#resyncAll').prop('disabled', busy)
            .html(busy ? '<i class="fas fa-spinner fa-spin"></i> Syncing…' : '<i class="fas fa-sync-alt"></i> Resync All');

        const stopping = busy && !!p.stop_requested;
        $('#stopAll').toggle(busy);
        $('.sync-stop').prop('disabled', false).data('force', stopping)
            .html(stopping ? '<i class="fas fa-skull-crossbones"></i> Force Stop' : '<i class="fas fa-stop"></i> Stop');
        $('#stopAll').html(stopping ? '<i class="fas fa-skull-crossbones"></i> Force Stop' : '<i class="fas fa-stop"></i> Stop Sync');

        if (busy) {
            const pct = p.percent || 0;
            $('#syncWidget').show();
            $('#syncTitle').text(stopping ? 'Stopping… (use Force Stop if stuck)'
                : p.status === 'queued' ? 'Starting sync…'
                : 'Syncing cameras' + (p.source === 'manual' ? ' (manual)' : ''));
            $('#syncPercent').text(pct.toFixed(1) + '%');
            $('#syncBar').css('width', pct + '%');
            $('#syncCurrent').text(p.current ? 'Now: ' + p.current : '');
            $('#syncCounts').text(
                (p.total ? `NVR ${Math.min((p.done || 0) + 1, p.total)} of ${p.total}` : '') +
                (p.cam_total ? ` · camera ${p.cam_done}/${p.cam_total}` : '') +
                (p.started_at ? ` · started ${p.started_at.substring(11, 16)}` : ''));
        } else {
            $('#syncWidget').hide();
        }

        let info = '';
        if (p.status === 'finished' && p.finished_at) info = 'Last sync finished: ' + p.finished_at.substring(0, 16);
        else if (p.status === 'stopped') info = 'Last sync stopped unexpectedly';
        else if (p.status === 'failed') info = 'Last sync failed';
        else if (busy && p.started_at) info = 'Sync running since ' + p.started_at.substring(0, 16);
        $('#syncLastInfo').text(info);

        if (wasRunning && !busy && (p.status === 'finished' || p.status === 'stopped')) {
            toast(p.status === 'stopped' ? 'Sync stopped — reloading data…' : 'Sync finished — reloading data…');
            setTimeout(() => window.location.reload(), 1500);
        }
        wasRunning = busy;
    }

    function renderRows(nvrs) {
        pageIds.forEach(id => {
            const n = nvrs[id];
            const busy = !!(n && n.running);
            const $btn = $(`.resync-nvr[data-id="${id}"]`);
            const stopping = busy && n.stopping;
            $btn.data('running', busy).data('force', !!stopping)
                .toggleClass('btn-warning', !busy).toggleClass('btn-danger', busy)
                .prop('disabled', false)
                .attr('title', stopping ? 'Force stop (kill the process)' : busy ? 'Stop this resync' : 'Resync this NVR')
                .html(stopping ? '<i class="fas fa-skull-crossbones"></i>'
                    : busy ? `<i class="fas fa-stop"></i>${n.percent ? ' ' + Math.round(n.percent) + '%' : ''}`
                    : '<i class="fas fa-sync-alt"></i>');
            if (rowRunning[id] && !busy) {
                toast((n && n.status === 'stopped' ? 'Resync stopped for ' : 'Resync finished for ') + $btn.data('name') + ' — reloading…');
                setTimeout(() => window.location.reload(), 1500);
            }
            rowRunning[id] = busy;
        });
    }

    function renderOverall(o) {
        if (!o) return;
        const camPct = o.cam_total ? (o.cam_done / o.cam_total * 100) : 0;
        $('#overallPercent').text(camPct.toFixed(1) + '%');
        $('#overallBar').css('width', camPct + '%');
        $('#overallCounts').text(`NVRs ${o.nvr_done} / ${o.nvr_total} · cameras ${(+o.cam_done).toLocaleString()} / ${(+o.cam_total).toLocaleString()}`);
    }

    function poll() {
        $.getJSON(STATUS_URL, { ids: pageIds })
            .done(res => { renderAll(res.all || {}); renderRows(res.nvrs || {}); renderOverall(res.overall); })
            .always(() => setTimeout(poll, 5000));
    }
    poll();

    function resync(data, $btn) {
        $btn.prop('disabled', true);
        $.post(RESYNC_URL, Object.assign({ _token: CSRF }, data))
            .done(res => { toast(res.message); setTimeout(() => $.getJSON(STATUS_URL, { ids: pageIds }).done(r => { renderAll(r.all || {}); renderRows(r.nvrs || {}); }), 800); })
            .fail(xhr => { toast(xhr.responseJSON?.message || 'Could not start resync.', false); $btn.prop('disabled', false); });
    }

    $('#resyncAll').on('click', function () {
        if (!confirm('Resync all NVRs now? The first full recording read can take many hours.')) return;
        resync({}, $(this));
    });

    function stop(data, $btn) {
        $btn.prop('disabled', true);
        $.post(STOP_URL, Object.assign({ _token: CSRF }, data))
            .done(res => toast(res.message))
            .fail(xhr => { toast(xhr.responseJSON?.message || 'Could not stop the sync.', false); $btn.prop('disabled', false); });
    }

    $(document).on('click', '.resync-nvr', function () {
        const $btn = $(this);
        if ($btn.data('running')) {
            const force = !!$btn.data('force');
            if (confirm((force ? 'Force stop (kill) the resync of ' : 'Stop the resync of ') + $btn.data('name') + '?'))
                stop({ live_stream_id: $btn.data('id'), force: force ? 1 : 0 }, $btn);
        } else {
            resync({ live_stream_id: $btn.data('id') }, $btn);
        }
    });

    $(document).on('click', '.sync-stop', function () {
        const force = !!$(this).data('force');
        const msg = force
            ? 'The sync has not stopped yet. Force stop (kill the process) now? Data saved so far is kept.'
            : 'Stop the running sync? It stops after the current camera; data saved so far is kept.';
        if (!confirm(msg)) return;
        stop({ force: force ? 1 : 0 }, $(this));
    });
});
</script>

@endsection
