@extends('admin.admin_master')
@section('admin')

<div class="page-content">
    <div class="container-fluid">

        {{-- Page Header --}}
        <div class="row">
            <div class="col-12">
                <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                    <h4 class="mb-sm-0">📷 Camera Stats Report</h4>
                    <a href="{{ route('reports.camera.export', request()->query()) }}" class="btn btn-success">
                        ⬇ Export Excel
                    </a>
                </div>
            </div>
        </div>

        {{-- Filters --}}
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('reports.camera') }}">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Region</label>
                            <select name="region" class="form-select" onchange="this.form.submit()">
                                <option value="">All Regions</option>
                                @foreach($regions as $r)
                                    <option value="{{ $r }}" {{ $region == $r ? 'selected' : '' }}>{{ $r }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Warehouse</label>
                            <select name="warehouse" class="form-select">
                                <option value="">All Warehouses</option>
                                @foreach($warehouses as $w)
                                    <option value="{{ $w }}" {{ $warehouse == $w ? 'selected' : '' }}>{{ $w }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Date From</label>
                            <input type="date" name="date_from" class="form-control" value="{{ $dateFrom }}">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Date To</label>
                            <input type="date" name="date_to" class="form-control" value="{{ $dateTo }}">
                        </div>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn-primary w-100">🔍 Filter</button>
                            <a href="{{ route('reports.camera') }}" class="btn btn-secondary w-100">✖ Clear</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        {{-- Region Wise Summary --}}
        <div class="card mb-4">
            <div class="card-header fw-bold">🗺 Region Wise Summary</div>
            <div class="card-body p-0">
                <table class="table table-bordered table-hover mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>Region</th>
                            <th>Total Cameras</th>
                            <th>Online</th>
                            <th>Offline</th>
                            <th>Online %</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($regionSummary as $row)
                        @php $pct = $row->total > 0 ? round(($row->online / $row->total) * 100, 1) : 0; @endphp
                        <tr>
                            <td>{{ $row->ro_name }}</td>
                            <td>{{ $row->total }}</td>
                            <td class="text-success fw-bold">{{ $row->online }}</td>
                            <td class="text-danger fw-bold">{{ $row->offline }}</td>
                            <td>
                                <div class="progress" style="height:20px;">
                                    <div class="progress-bar bg-success" style="width:{{ $pct }}%">{{ $pct }}%</div>
                                </div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Per Warehouse Detail Table --}}
        <div class="card">
            <div class="card-header fw-bold d-flex justify-content-between align-items-center">
                <span>🏭 Per Warehouse Stats</span>
                {{-- Search Bar --}}
                <input type="text" id="tableSearch" class="form-control w-25"
                    placeholder="🔍 Search warehouse, region...">
            </div>
            <div class="card-body p-0">
                <table class="table table-bordered table-hover mb-0" id="warehouseTable">
                    <thead class="table-dark">
                        <tr>
                            <th>Date</th>
                            <th>Region</th>
                            <th>Warehouse</th>
                            <th>NVR/DVR</th>
                            <th>Total</th>
                            <th>Online</th>
                            <th>Offline</th>
                            <th>Online %</th>
                        </tr>
                    </thead>
                    <tbody id="warehouseBody">
                        @foreach($snapshots as $row)
                        @php $pct = $row->total_cameras > 0 ? round(($row->online_cameras / $row->total_cameras) * 100, 1) : 0; @endphp
                        <tr>
                            <td>{{ \Carbon\Carbon::parse($row->snapshot_date)->format('d-m-Y') }}</td>
                            <td>{{ $row->ro_name }}</td>
                            <td>{{ $row->wh_name }}</td>
                            <td><span class="badge bg-secondary">{{ $row->nvr_dvr }}</span></td>
                            <td>{{ $row->total_cameras }}</td>
                            <td class="text-success fw-bold">{{ $row->online_cameras }}</td>
                            <td class="text-danger fw-bold">{{ $row->offline_cameras }}</td>
                            <td>{{ $pct }}%</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{-- Pagination --}}
            <div class="card-footer">
                <nav>
                    <ul class="pagination pagination-sm mb-0" style="flex-wrap: wrap;">
                        @if($snapshots->onFirstPage())
                            <li class="page-item disabled"><span class="page-link">Previous</span></li>
                        @else
                            <li class="page-item"><a class="page-link" href="{{ $snapshots->previousPageUrl() }}">Previous</a></li>
                        @endif

                        @foreach($snapshots->getUrlRange(1, $snapshots->lastPage()) as $page => $url)
                            <li class="page-item {{ $page == $snapshots->currentPage() ? 'active' : '' }}">
                                <a class="page-link" href="{{ $url }}">{{ $page }}</a>
                            </li>
                        @endforeach

                        @if($snapshots->hasMorePages())
                            <li class="page-item"><a class="page-link" href="{{ $snapshots->nextPageUrl() }}">Next</a></li>
                        @else
                            <li class="page-item disabled"><span class="page-link">Next</span></li>
                        @endif
                    </ul>
                </nav>
                <small class="text-muted mt-1 d-block">
                    Showing {{ $snapshots->firstItem() }} to {{ $snapshots->lastItem() }} of {{ $snapshots->total() }} results
                </small>
            </div>
        </div>

    </div>
</div>

{{-- Search Script --}}
<script>
    document.getElementById('tableSearch').addEventListener('keyup', function () {
        const search = this.value.toLowerCase();
        const rows   = document.querySelectorAll('#warehouseBody tr');
        rows.forEach(row => {
            const text = row.innerText.toLowerCase();
            row.style.display = text.includes(search) ? '' : 'none';
        });
    });
</script>

@endsection