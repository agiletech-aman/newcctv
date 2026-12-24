@extends('admin.admin_master')
@section('admin')

<style>
    #datatable {
        border-collapse: separate;
        border-spacing: 0;
        width: max-content !important;
        min-width: 100%;
    }

    .current-status-scroll {
        height: calc(100vh - 120px);
        height: calc(100dvh - 120px);
        overflow: auto;
    }

    .current-status-table {
        height: auto;
        min-height: 0;
        overflow: visible;
    }

    .current-status-table .dataTables_wrapper > .row:first-child,
    .current-status-table .dataTables_wrapper > .row:last-child {
        position: relative;
        z-index: 9;
        width: 100%;
        margin-right: 0;
        margin-left: 0;
        background-color: #fff;
    }

    .current-status-table .dataTables_wrapper > .row:first-child {
        justify-content: flex-end;
    }

    .current-status-table .dataTables_wrapper > .row:first-child > [class*="col-"]:last-child {
        flex: 0 0 auto;
        width: auto;
        max-width: 100%;
        margin-left: auto;
    }

    .current-status-table .dataTables_filter {
        text-align: right !important;
    }

    #datatable thead th {
        position: sticky;
        top: 0;
        z-index: 4;
        color: #fff;
        background-color: #071a38 !important;
    }

    #datatable thead tr:nth-child(2) th {
        top: var(--current-status-heading-height, 42px);
    }

    #datatable .sticky-serial,
    #datatable .sticky-region,
    #datatable .sticky-warehouse {
        position: sticky;
    }

    #datatable .sticky-serial {
        left: 0;
        min-width: 70px;
        width: 70px !important;
        max-width: 70px;
        z-index: 6;
    }

    #datatable tbody tr:nth-child(odd) > td {
        background-color: #fff !important;
    }

    #datatable tbody tr:nth-child(even) > td {
        background-color: #f5f7fa !important;
    }

    #datatable tbody tr:hover > td {
        background-color: #edf2f7 !important;
    }

    #datatable .column-group-end {
        border-right: 2px solid #94a3b8 !important;
    }

    #datatable .sticky-region {
        left: 70px;
        min-width: 180px;
        width: 180px !important;
        max-width: 180px;
        z-index: 6;
    }

    #datatable .sticky-warehouse {
        left: 250px;
        min-width: 230px;
        width: 230px !important;
        max-width: 230px;
        z-index: 6;
        box-shadow: 4px 0 6px -4px rgba(0, 0, 0, .35);
    }

    #datatable thead .sticky-serial,
    #datatable thead .sticky-region,
    #datatable thead .sticky-warehouse {
        background-color: #071a38 !important;
        z-index: 8;
    }
</style>

<div class="page-content">
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                    <div>
                        <h4 class="mb-sm-0">Current Camera Status</h4>
                        <small class="text-muted">Latest status for {{ $statuses->count() }} warehouses</small>
                    </div>
                    <a href="{{ route('current.status.export', array_filter(['date_from' => $dateFrom, 'date_to' => $dateTo])) }}" class="btn btn-success">
                        <i class="ri-file-excel-2-line me-1"></i> Export Excel
                    </a>
                </div>
            </div>
        </div>

        <div class="current-status-scroll">
        <div class="card mb-4 current-status-filter">
            <div class="card-body">
                    @if(isset($errors) && $errors->any())
                        <div class="alert alert-danger py-2">
                            Please select a valid Date From and Date To range.
                        </div>
                    @endif
                    <form method="GET" action="{{ route('current.status') }}">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-5">
                                <label class="form-label fw-semibold">Date From</label>
                                <input type="date" name="date_from" class="form-control" value="{{ $dateFrom }}">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label fw-semibold">Date To</label>
                                <input type="date" name="date_to" class="form-control" value="{{ $dateTo }}">
                            </div>
                            <div class="col-md-2 d-flex gap-2">
                                <button type="submit" class="btn btn-primary flex-fill">
                                    <i class="ri-filter-line me-1"></i> Filter Data
                                </button>
                                <a href="{{ route('current.status') }}" class="btn btn-secondary flex-fill">Clear</a>
                            </div>
                        </div>
                    </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive current-status-table">
                    <table id="datatable" data-page-length="250" class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            @if($isDateFiltered)
                                <tr>
                                    <th rowspan="2" class="align-middle sticky-serial">S.No.</th>
                                    <th rowspan="2" class="align-middle sticky-region">Region</th>
                                    <th rowspan="2" class="align-middle sticky-warehouse column-group-end">Warehouse</th>
                                    <th colspan="4" class="text-center column-group-end">Live Stream</th>
                                    @foreach($dates as $date)
                                        <th colspan="5" class="text-center column-group-end">{{ \Carbon\Carbon::parse($date)->format('d-M-Y') }}</th>
                                    @endforeach
                                </tr>
                                <tr>
                                    <th>Total Cameras</th>
                                    <th>Online Cameras</th>
                                    <th>Offline Cameras</th>
                                    <th class="column-group-end">Last Synced At</th>
                                    @foreach($dates as $date)
                                        <th>Total Camera</th>
                                        <th>Online Camera</th>
                                        <th>Offline Camera</th>
                                        <th>Created At</th>
                                        <th class="column-group-end">Updated At</th>
                                    @endforeach
                                </tr>
                            @else
                                <tr>
                                    <th class="sticky-serial">S.No.</th>
                                    <th class="sticky-region">Region</th>
                                    <th class="sticky-warehouse column-group-end">Warehouse</th>
                                    <th>Total Camera</th>
                                    <th>Online</th>
                                    <th>Offline</th>
                                    <th>Created At</th>
                                    <th>Updated At</th>
                                </tr>
                            @endif
                        </thead>
                        <tbody>
                            @forelse($statuses as $row)
                                <tr>
                                    <td class="sticky-serial">{{ $loop->iteration }}</td>
                                    <td class="sticky-region">{{ $row->region }}</td>
                                    <td class="sticky-warehouse column-group-end">{{ $row->warehouse }}</td>
                                    @if($isDateFiltered)
                                        <td class="fw-semibold">{{ $row->live_total_cameras }}</td>
                                        <td class="text-success fw-semibold">{{ $row->live_online_cameras }}</td>
                                        <td class="text-danger fw-semibold">{{ $row->live_offline_cameras }}</td>
                                        <td class="column-group-end">{{ $row->live_last_synced_at?->format('d-m-Y H:i:s') ?? '-' }}</td>
                                        @foreach($dates as $date)
                                            @php($status = $row->daily_statuses[$date])
                                            <td class="fw-semibold">{{ $status['total'] }}</td>
                                            <td class="text-success fw-semibold">{{ $status['online'] }}</td>
                                            <td class="text-danger fw-semibold">{{ $status['offline'] }}</td>
                                            <td>{{ $status['created_at']?->format('H:i:s') ?? '-' }}</td>
                                            <td class="column-group-end">{{ $status['updated_at']?->format('H:i:s') ?? '-' }}</td>
                                        @endforeach
                                    @else
                                        <td class="fw-semibold">{{ $row->total_cameras }}</td>
                                        <td><span class="badge bg-success">{{ $row->online_cameras }}</span></td>
                                        <td><span class="badge {{ $row->offline_cameras > 0 ? 'bg-danger' : 'bg-success' }}">{{ $row->offline_cameras }}</span></td>
                                        <td>{{ $row->created_at?->format('d-m-Y H:i:s') ?? '-' }}</td>
                                        <td>{{ $row->updated_at?->format('d-m-Y H:i:s') ?? '-' }}</td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $isDateFiltered ? 7 + ($dates->count() * 5) : 8 }}" class="text-center text-muted py-4">No warehouse status found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const table = document.getElementById('datatable');
        const firstHeadingRow = table?.querySelector('thead tr:first-child');
        const scrollContainer = document.querySelector('.current-status-scroll');
        const filterCard = scrollContainer?.querySelector('.current-status-filter');
        const fixedDataTableRows = scrollContainer?.querySelectorAll(
            '.dataTables_wrapper > .row:first-child, .dataTables_wrapper > .row:last-child'
        );

        const updateHeadingOffset = function () {
            if (table && firstHeadingRow) {
                table.style.setProperty(
                    '--current-status-heading-height',
                    firstHeadingRow.getBoundingClientRect().height + 'px'
                );
            }
        };

        updateHeadingOffset();
        window.addEventListener('resize', updateHeadingOffset);

        const keepDataTableControlsInView = function () {
            if (filterCard) {
                filterCard.style.width = scrollContainer.clientWidth + 'px';
                filterCard.style.transform = 'translateX(' + scrollContainer.scrollLeft + 'px)';
            }

            fixedDataTableRows?.forEach(function (row) {
                row.style.width = scrollContainer.clientWidth + 'px';
                row.style.transform = 'translateX(' + scrollContainer.scrollLeft + 'px)';
            });
        };

        keepDataTableControlsInView();
        scrollContainer?.addEventListener('scroll', keepDataTableControlsInView, { passive: true });
        window.addEventListener('resize', keepDataTableControlsInView);
    });
</script>

@endsection
