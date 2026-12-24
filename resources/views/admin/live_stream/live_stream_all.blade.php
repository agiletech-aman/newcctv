@extends('admin.admin_master')
@section('admin')

<style>
/* Camera Modal Fix */
#cameraModal {
    position: fixed !important;
    top: 0 !important;
    left: 0 !important;
    width: 100% !important;
    height: 100% !important;
    overflow-x: hidden !important;
    overflow-y: auto !important;
    z-index: 99999 !important;
}

#cameraModal .modal-dialog {
    position: relative;
    width: auto;
    margin: 1.75rem auto;
    pointer-events: none;
}

#cameraModal .modal-content {
    position: relative;
    pointer-events: auto;
}

#cameraModal.show {
    display: block !important;
}

.modal-backdrop {
    z-index: 99990 !important;
}
</style>


<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
<div class="page-content">
    <div class="container-fluid">

        <!-- start page title -->
        <div class="row">
            <div class="col-12">
                <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                    <h4 class="mb-sm-0">Live Stream All</h4>

                    <div class="page-title-right">
                        <!--   <a href="#" class="btn btn-info" data-bs-toggle="modal" data-bs-target=".import-excel">Import Excel</a>-->
                    </div>
                </div>
            </div>
        </div>
        <!-- end page title -->

        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">

                        @if (session('message'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <p>{{ session('message') }}</p>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                        @endif

                        @if ($errors->any())
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <ul>
                                @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                        @endif

                        {{-- Summary Cards --}}
                        @php
                        $totalCameras = $live_stream->sum(fn($item) => (int) ($item->channel ?? 0));
                        $totalOnline = $live_stream->sum(fn($item) => (int) ($item->online_cameras ?? 0));
                        $totalOffline = $live_stream->sum(fn($item) => (int) ($item->offline_cameras ?? 0));
                        $totalUnknown = $totalCameras - $totalOnline - $totalOffline;
                        $totalNvrs = $live_stream->count();
                        $unreachableNvr = $live_stream->filter(fn($item) => is_null($item->last_synced_at))->count();
                        $reachableNvr = $totalNvrs - $unreachableNvr;
                        @endphp

                        <div class="row mb-4">
                            <div class="col-md-2 col-sm-4 col-6 mb-3">
                                <div class="card text-white bg-primary text-center py-3">
                                    <div class="card-body p-2">
                                        <h3 class="mb-0">{{ $totalNvrs }}</h3>
                                        <small>Total NVRs</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-2 col-sm-4 col-6 mb-3">
                                <div class="card text-white bg-secondary text-center py-3">
                                    <div class="card-body p-2">
                                        <h3 class="mb-0">{{ $totalCameras }}</h3>
                                        <small>Total Cameras</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-2 col-sm-4 col-6 mb-3">
                                <div class="card text-white bg-success text-center py-3">
                                    <div class="card-body p-2">
                                        <h3 class="mb-0">{{ $totalOnline }}</h3>
                                        <small>Online Cameras</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-2 col-sm-4 col-6 mb-3">
                                <div class="card text-white bg-danger text-center py-3">
                                    <div class="card-body p-2">
                                        <h3 class="mb-0">{{ $totalOffline }}</h3>
                                        <small>Offline Cameras</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-2 col-sm-4 col-6 mb-3">
                                <div class="card text-white bg-warning text-center py-3">
                                    <div class="card-body p-2">
                                        <h3 class="mb-0">{{ $totalUnknown }}</h3>
                                        <small>Unknown Cameras</small>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-2 col-sm-4 col-6 mb-3">
                                <div class="card text-white bg-dark text-center py-3">
                                    <div class="card-body p-2">
                                        <h3 class="mb-0 text-white">{{ $unreachableNvr }}</h3>
                                        <small>NVR Unreachable</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <h4 class="card-title">Live Stream All Data</h4><br>

                        <table id="example1" class="table table-bordered dt-responsive nowrap"
                            style="border-collapse: collapse; border-spacing: 0; width: 100%;">
                            <thead>
                                <tr>
                                    <th>Sl</th>
                                    <th>Region</th>
                                    <th>Warehouse</th>
                                    <th>NVR/DVR</th>
                                    <th>Static IP</th>
                                    <th>Port</th>
                                    <th>Username</th>
                                    <th>Password</th>
                                    <th>Channel</th>
                                    <th>Camera Status</th>
                                    <th>NVR Status</th>
                                    <th>Last Synced</th>
                                    <th>Created At</th>
                                    <th>Updated At</th>
                                    <th>RTSP URL</th>
                                    <th>Website URL</th>
                                    <th>Action</th>
                                </tr>
                            </thead>

                            <tbody>
                                @php $i = 1; @endphp
                                @foreach($live_stream as $item)
                                @php
                                $rtsp_url = $item->nvr_dvr == "DVR"
                                    ? "rtsp://{$item->username}:{$item->password}@{$item->static_ip}:{$item->port}/cam/realmonitor?channel=1&subtype=1"
                                    : "rtsp://{$item->username}:{$item->password}@{$item->static_ip}:{$item->port}/Streaming/Channels/101";

                                $totalCam = (int) ($item->channel ?? 0);
                                $online = (int) ($item->online_cameras ?? 0);
                                $offline = (int) ($item->offline_cameras ?? 0);
                                $unknown = $totalCam - $online - $offline;

                                $isReachable = !is_null($item->last_synced_at);

                                $rowClass = '';
                                if (!$isReachable) {
                                    $rowClass = 'table-secondary';
                                } elseif ($offline > 0) {
                                    $rowClass = 'table-danger';
                                } elseif ($online === $totalCam) {
                                    $rowClass = 'table-success';
                                }

                                $percent = $totalCam > 0 ? round(($online / $totalCam) * 100) : 0;
                                @endphp

                                <tr class="{{ $rowClass }}">
                                    <td>{{ $i++ }}</td>
                                    <td>{{ $item->ro_name }}</td>
                                    <td>{{ $item->wh_name }}</td>
                                    <td>{{ $item->nvr_dvr }}</td>
                                    <td>{{ $item->static_ip }}</td>
                                    <td>{{ $item->port }}</td>
                                    <td>{{ $item->username }}</td>
                                    <td>{{ $item->password }}</td>
                                    <td>{{ $item->channel }}</td>

                                    {{-- Camera Status --}}
                                    <td>
                                        @if(!$isReachable)
                                        <span class="badge bg-secondary">Unknown</span>
                                        @else
                                        <div class="d-flex gap-1 flex-wrap">
                                            <span class="badge bg-success" title="Online">✔ {{ $online }}</span>
                                            <span class="badge bg-danger" title="Offline">✘ {{ $offline }}</span>
                                            @if($unknown > 0)
                                            <span class="badge bg-warning text-dark" title="Unknown">? {{ $unknown }}</span>
                                            @endif
                                        </div>
                                        <div class="progress mt-1" style="height:6px;" title="{{ $percent }}% online">
                                            <div class="progress-bar bg-success" style="width: {{ $percent }}%"></div>
                                            <div class="progress-bar bg-danger" style="width: {{ 100 - $percent }}%"></div>
                                        </div>
                                        <small class="text-muted">{{ $percent }}% online</small>
                                        @endif
                                    </td>

                                    {{-- NVR Status --}}
                                    <td class="text-center">
                                        @if(!$isReachable)
                                        <span class="badge bg-secondary">
                                            <i class="fas fa-question-circle"></i> Unreachable
                                        </span>
                                        @elseif($offline === 0 && $online > 0)
                                        <span class="badge bg-success">
                                            <i class="fas fa-check-circle"></i> All Online
                                        </span>
                                        @elseif($offline > 0 && $online === 0)
                                        <span class="badge bg-danger">
                                            <i class="fas fa-times-circle"></i> All Offline
                                        </span>
                                        @else
                                        <span class="badge bg-warning text-dark">
                                            <i class="fas fa-exclamation-triangle"></i> Partial
                                        </span>
                                        @endif
                                    </td>

                                    {{-- Last Synced --}}
                                    <td>
                                        @if($item->last_synced_at)
                                        <small>{{ \Carbon\Carbon::parse($item->last_synced_at)->diffForHumans() }}</small>
                                        @else
                                        <small class="text-muted">Never</small>
                                        @endif
                                    </td>

                                    {{-- Created At --}}
                                    <td>
                                        <small>{{ $item->created_at ? \Carbon\Carbon::parse($item->created_at)->format('d M Y, h:i A') : '-' }}</small>
                                    </td>

                                    {{-- Updated At --}}
                                    <td>
                                        <small>{{ $item->updated_at ? \Carbon\Carbon::parse($item->updated_at)->format('d M Y, h:i A') : '-' }}</small>
                                    </td>

                                    <td>
                                        <small>{{ $rtsp_url }}</small>
                                    </td>

                                    <td>
                                        <small>{{ route('cwc.links', ['slug' => $item->wh_slug]) }}</small>
                                    </td>

                                   <td>
    <a href="{{ route('edit.live_stream', $item->id) }}"
        class="btn btn-info btn-sm" title="Edit">
        <i class="fas fa-edit"></i>
    </a>

    <button type="button"
        class="btn btn-primary btn-sm view-camera"
        data-id="{{ $item->id }}"
        title="Camera">
        <i class="fas fa-camera"></i>
    </button>

    <a target="_blank"
        href="{{ route('cwc.links', ['slug' => $item->wh_slug]) }}"
        class="btn btn-info btn-sm" title="View">
        <i class="fas fa-eye"></i>
    </a>

    <a href="{{ route('delete.live_stream', $item->id) }}"
        class="btn btn-danger btn-sm" id="delete" title="Delete">
        <i class="fas fa-trash-alt"></i>
    </a>
</td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>
<!-- Camera Modal -->
<div class="modal fade" id="cameraModal" tabindex="-1"
     aria-labelledby="cameraModalLabel" aria-hidden="true">

    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title" id="cameraModalLabel">
                    <i class="fas fa-camera me-2"></i>
                    Camera Details
                </h5>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Close">
                </button>
            </div>

            <div class="modal-body">

                <!-- Loader -->
                <div id="cameraLoader" class="text-center py-5">
                    <i class="fas fa-spinner fa-spin fa-2x"></i>
                    <p class="mt-2 mb-0">Loading camera details...</p>
                </div>

                <!-- Camera Data -->
                <div id="cameraData" style="display:none;">

                    <!-- Summary Cards -->
                    <div class="row g-3 mb-4">

                        <div class="col-md-4">
                            <div class="card border-0 shadow-sm h-100 mb-0">
                                <div class="card-body d-flex align-items-center">
                                    <div class="bg-primary text-white rounded p-3 me-3">
                                        <i class="fas fa-video fa-lg"></i>
                                    </div>

                                    <div>
                                        <div class="text-muted small">
                                            Total Cameras
                                        </div>
                                        <h4 class="mb-0 fw-bold" id="totalCameras">
                                            0
                                        </h4>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card border-0 shadow-sm h-100 mb-0">
                                <div class="card-body d-flex align-items-center">
                                    <div class="bg-success text-white rounded p-3 me-3">
                                        <i class="fas fa-check"></i>
                                    </div>

                                    <div>
                                        <div class="text-muted small">
                                            Online
                                        </div>
                                        <h4 class="mb-0 fw-bold text-success"
                                            id="onlineCameras">
                                            0
                                        </h4>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="card border-0 shadow-sm h-100 mb-0">
                                <div class="card-body d-flex align-items-center">
                                    <div class="bg-danger text-white rounded p-3 me-3">
                                        <i class="fas fa-times"></i>
                                    </div>

                                    <div>
                                        <div class="text-muted small">
                                            Offline
                                        </div>
                                        <h4 class="mb-0 fw-bold text-danger"
                                            id="offlineCameras">
                                            0
                                        </h4>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- Camera Table -->
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Channel</th>
                                    <th>Name</th>
                                    <th>IP</th>
                                    <th>Status</th>
                                    <th>Last Sync</th>
                                    <th>Rec. From</th>
                                    <th>Rec. To</th>
                                    <th>Days</th>
                                    <th>Recorded</th>
                                    <th>Gaps</th>
                                    <th>Gap Time</th>
                                    <th>Rec. Checked</th>
                                </tr>
                            </thead>

                            <tbody id="cameraTableBody"></tbody>
                        </table>
                    </div>

                </div>

                <!-- Error -->
                <div id="cameraError"
                     class="alert alert-danger mb-0"
                     style="display:none;">
                </div>

            </div>

        </div>
    </div>
</div>

<div class="modal fade import-excel" tabindex="-1" role="dialog" aria-labelledby="mySmallModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Import Excel</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form action="{{ route('import.live.streams') }}" method="post" enctype="multipart/form-data">
                    @csrf
                    <div class="row mb-3">
                        <div class="col-md-12">
                            <label>Select Live Stream Excel</label><code>*</code>
                            <a href="{{ asset('upload/live-stream-sample.xlsx') }}" download="" target="_blank" rel="noopener noreferrer" class="float-end">(Sample File)</a>
                            <input type="file" class="form-control" name="excel_file" id="excel_file" required accept=".xls, .xlsx">
                        </div>
                    </div>
                    <input type="submit" class="btn btn-info waves-effect waves-light" value="Import Excel">
                </form>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('backend/assets/plugins/datatables/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('backend/assets/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js') }}"></script>
<script src="{{ asset('backend/assets/plugins/datatables-responsive/js/dataTables.responsive.min.js') }}"></script>
<script src="{{ asset('backend/assets/plugins/datatables-responsive/js/responsive.bootstrap4.min.js') }}"></script>
<script src="{{ asset('backend/assets/plugins/datatables-buttons/js/dataTables.buttons.min.js') }}"></script>
<script src="{{ asset('backend/assets/plugins/datatables-buttons/js/buttons.bootstrap4.min.js') }}"></script>
<script src="{{ asset('backend/assets/plugins/jszip/jszip.min.js') }}"></script>
<script src="{{ asset('backend/assets/plugins/pdfmake/pdfmake.min.js') }}"></script>
<script src="{{ asset('backend/assets/plugins/pdfmake/vfs_fonts.js') }}"></script>
<script src="{{ asset('backend/assets/plugins/datatables-buttons/js/buttons.html5.min.js') }}"></script>
<script src="{{ asset('backend/assets/plugins/datatables-buttons/js/buttons.print.min.js') }}"></script>
<script src="{{ asset('backend/assets/plugins/datatables-buttons/js/buttons.colVis.min.js') }}"></script>
<script src="https://cdn.datatables.net/select/1.4.0/js/dataTables.select.min.js"></script>

  <script>
(function () {
    let liveStreamId = null;

    const esc = v => $('<div>').text(v ?? '').html();
    const dt  = v => v ? esc(String(v).substring(0, 16)) : '-';
    const dur = m => {
        m = Math.round(+m || 0);
        const d = Math.floor(m / 1440), h = Math.floor(m % 1440 / 60), mm = m % 60;
        return (d ? d + 'd ' : '') + (d || h ? h + 'h ' : '') + mm + 'm';
    };

    function resetModal() {
        $('#cameraLoader').show();
        $('#cameraData').hide();
        $('#cameraError').hide();
        $('#cameraTableBody').html('');
        $('#totalCameras, #onlineCameras, #offlineCameras').text(0);
    }

    function recordingCells(camera, index) {
        let note = '';
        if (camera.rec_status === 'error') {
            note = `<span class="badge bg-danger" title="${esc(camera.rec_error)}">Rec. Error</span>`;
        } else if (camera.rec_status === 'no_recording') {
            note = '<span class="badge bg-secondary">No Recording</span>';
        } else if (!camera.rec_status) {
            note = '<span class="text-muted small">Not checked</span>';
        }

        const gaps = camera.rec_gap_count > 0
            ? `<a href="#" class="badge bg-warning text-dark rec-gap-toggle" data-i="${index}">${camera.rec_gap_count} ▾</a>`
            : (camera.rec_status === 'ok' ? '<span class="badge bg-success">0</span>' : '-');

        return (note ? `<td colspan="2">${note}</td>` : `<td>${dt(camera.rec_from)}</td><td>${dt(camera.rec_to)}</td>`)
            + `<td>${camera.rec_days || 0}</td>`
            + `<td>${dur(camera.rec_minutes)}</td>`
            + `<td>${gaps}</td>`
            + `<td>${camera.rec_gap_minutes ? dur(camera.rec_gap_minutes) : '-'}</td>`
            + `<td><small>${dt(camera.rec_checked_at)}</small></td>`;
    }

    function gapRow(camera, index) {
        const list = camera.rec_gaps || [];
        if (!list.length) return '';
        const rows = list.map((g, n) =>
            `<tr><td>${n + 1}</td><td>${esc(g.start)}</td><td>${esc(g.end)}</td><td>${dur(g.minutes)}</td></tr>`).join('');
        const more = camera.rec_gap_count > list.length
            ? `<tr><td colspan="4" class="text-muted">… ${camera.rec_gap_count - list.length} more gaps not stored</td></tr>` : '';
        return `<tr class="rec-gaps-${index}" style="display:none;"><td></td><td colspan="11">
            <table class="table table-sm table-bordered mb-0">
                <thead><tr><th>#</th><th>Gap Start</th><th>Gap End</th><th>Duration</th></tr></thead>
                <tbody>${rows}${more}</tbody>
            </table></td></tr>`;
    }

    function render(response) {
        $('#cameraLoader').hide();

        if (!(response.success && response.data && response.data.length > 0)) {
            $('#cameraError').text('No camera data found for this live stream.').show();
            return;
        }

        let html = '', online = 0, offline = 0;

        $.each(response.data, function (index, camera) {
            const isOnline = Number(camera.online) === 1;
            isOnline ? online++ : offline++;

            const status = isOnline
                ? '<span class="badge bg-success"><i class="fas fa-circle me-1"></i>Online</span>'
                : '<span class="badge bg-danger"><i class="fas fa-circle me-1"></i>Offline</span>';

            html += `<tr>
                <td>${esc(camera.channel_no) || '-'}</td>
                <td>${esc(camera.camera_name) || '-'}</td>
                <td>${esc(camera.device_ip) || '-'}</td>
                <td>${status}</td>
                <td>${esc(camera.last_synced_at) || '-'}</td>
                ${recordingCells(camera, index)}
            </tr>${gapRow(camera, index)}`;
        });

        $('#totalCameras').text(response.data.length);
        $('#onlineCameras').text(online);
        $('#offlineCameras').text(offline);
        $('#cameraTableBody').html(html);
        $('#cameraData').show();
    }

    function fail(xhr) {
        $('#cameraLoader').hide();
        const message = (xhr.responseJSON && xhr.responseJSON.message) || 'Unable to fetch camera details.';
        $('#cameraError').text(message).show();
        console.error('Camera Details Error:', xhr);
    }

    // Open modal: stored data from camera_details
    $(document).on('click', '.view-camera', function () {
        liveStreamId = $(this).data('id');
        resetModal();
        $('#cameraModal').modal('show');

        $.ajax({
            url: "{{ route('live_stream.camera.details') }}",
            type: "GET",
            data: { live_stream_id: liveStreamId },
            success: render,
            error: fail
        });
    });

    // Show / hide gap list
    $(document).on('click', '.rec-gap-toggle', function (e) {
        e.preventDefault();
        $('.rec-gaps-' + $(this).data('i')).toggle();
    });
})();
</script>
<script type="text/javascript">
    $("#example1").DataTable({
        language: {
            paginate: {
                previous: "<i class='mdi mdi-chevron-left'>",
                next: "<i class='mdi mdi-chevron-right'>",
            },
        },
        drawCallback: function() {
            $(".dataTables_paginate > .pagination").addClass("pagination-rounded");
        },
        "aaSorting": [],
        "responsive": true,
        "lengthChange": true,
        "autoWidth": false,
        "buttons": [{
            extend: "excel",
            text: "Excel",
            filename: "Live_Stream_Excel",
            exportOptions: {
                // 0=Sl, 1=Region, 2=Warehouse, 3=NVR/DVR, 4=StaticIP,
                // 5=Port(hidden), 6=Username(hidden), 7=Password(hidden),
                // 8=Channel, 9=CameraStatus, 10=NVRStatus, 11=LastSynced,
                // 12=CreatedAt, 13=UpdatedAt
                columns: [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15] // Include hidden columns in export
            }
        }],
        columnDefs: [{
            targets: [5, 6, 7],   // Port, Username, Password — hidden by default
            visible: false
        }],
    }).buttons().container().appendTo('#example1_wrapper .col-md-6:eq(0)');
</script>

<script>
    function confirmDelete(url) {
        if (confirm("Are you sure you want to delete this region?")) {
            window.location.href = url;
        }
    }
</script>

@endsection