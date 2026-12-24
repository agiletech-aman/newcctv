@extends('admin.admin_master')
@section('admin')

<div class="page-content">
    <div class="container-fluid">

        <div class="row">
            <div class="col-12">
                <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                    <h4 class="mb-sm-0">📅 Monthly Camera Report</h4>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" action="{{ route('reports.monthly') }}">
                    <div class="row g-3 align-items-end">

                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Region</label>
                            <select name="region" class="form-select">
                                <option value="">All Regions</option>
                                @foreach($regions as $r)
                                <option value="{{ $r }}" {{ $region == $r ? 'selected' : '' }}>
                                    {{ $r }}
                                </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Warehouse</label>
                            <select name="warehouse" class="form-select">
                                <option value="">All Warehouses</option>
                                @foreach($warehouses as $w)
                                <option value="{{ $w }}" {{ $warehouse == $w ? 'selected' : '' }}>
                                    {{ $w }}
                                </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Date From</label>
                            <input type="date"
                                name="date_from"
                                class="form-control"
                                value="{{ $dateFrom }}">
                        </div>

                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Date To</label>
                            <input type="date"
                                name="date_to"
                                class="form-control"
                                value="{{ $dateTo }}">
                        </div>

                        <div class="col-md-2">
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary">
                                    🔍 Filter Data
                                </button>

                                <a href="{{ route('reports.monthly') }}"
                                    class="btn btn-secondary">
                                    ✖
                                </a>

                            </div>
                        </div>

                    </div>

                    @if(request()->filled('date_from') || request()->filled('date_to') || request()->filled('region') || request()->filled('warehouse'))
                    <div class="mt-3 text-center">
                        <a href="{{ route('reports.monthly.export', request()->query()) }}"
                            class="btn btn-success">
                            ⬇ Download Excel
                        </a>
                    </div>
                    @endif

                </form>
            </div>
        </div>



    </div>
</div>

@endsection