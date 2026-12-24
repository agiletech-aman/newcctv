@extends('admin.admin_master')
@section('admin')

<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>

<div class="page-content">
    <div class="container-fluid">

        <div class="row">
            <div class="col-12">
                <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                    <h4 class="mb-sm-0">All User</h4>

                    <div class="page-title-right">
                        <a href="{{ route('add.user') }}" class="btn btn-info">Add User</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">

                        <h4 class="card-title">All User</h4><br><br>

                        <table id="example1" class="table table-bordered dt-responsive nowrap" style="width:100%;">
                            <thead>
                                <tr>
                                    <th>Sl</th>

                                    <th>Region</th>
                                    <th>Warehouse</th>
                                    <th>Name</th>
                                    <th>Username</th>
                                    <th>Unique Name</th>
                                    <th>Email</th>
                                    <th>Status</th>
                                    <th>Role</th>

                                    <!-- Hidden but exported -->
                                    <th>Password</th>

                                    <th>Action</th>
                                </tr>
                            </thead>

                            <tbody>
                                @php($i=1)
                                @foreach($alluser as $item)
                                <tr>
                                    <td>{{ $i++ }}</td>

                                    <td>{{ $item->region->name ?? '-' }}</td>
                                    <td>{{ $item->warehouse->name ?? '-' }}</td>
                                    <td>{{ $item->name }}</td>
                                    <td>{{ $item->username }}</td>
                                    <td>{{ $item->unique_name ?? '-' }}</td>
                                    <td>{{ $item->email }}</td>

                                    <td>
                                        @if($item->status=='active')
                                            <span class="badge bg-success">Active</span>
                                        @else
                                            <span class="badge bg-danger">Inactive</span>
                                        @endif
                                    </td>

                                    <td>
                                        @foreach($item->roles as $role)
                                            <span class="badge bg-danger">{{ $role->name }}</span>
                                        @endforeach
                                    </td>

                                    <!-- NEW DATA -->
                                    <td>cwc@123</td>

                                    <td>
                                        <a href="{{ route('edit.user',$item->id) }}" class="btn btn-info sm">
                                            <i class="fas fa-edit"></i>
                                        </a>

                                        <a href="{{ route('delete.user',$item->id) }}" class="btn btn-danger sm" id="delete">
                                            <i class="fas fa-trash-alt"></i>
                                        </a>

                                        @if($item->status=='active')
                                            <a href="{{ route('inactive.user',$item->id) }}" class="btn btn-primary">
                                                <i class="fas fa-thumbs-down"></i>
                                            </a>
                                        @else
                                            <a href="{{ route('active.user',$item->id) }}" class="btn btn-primary">
                                                <i class="fas fa-thumbs-up"></i>
                                            </a>
                                        @endif

                                        <a href="{{ route('user.passwordget',$item->id) }}" class="btn btn-danger sm">
                                            <i class="fas fa-key"></i>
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

<!-- JS  -->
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

<script type="text/javascript">
    $("#example1").DataTable({
        language: {
            paginate: {
                previous: "<i class='mdi mdi-chevron-left'>",
                next: "<i class='mdi mdi-chevron-right'>",
            },
        },
        drawCallback: function() {
            $(".dataTables_paginate > .pagination").addClass(
                "pagination-rounded"
            );

        },
        "aaSorting": [],
        "responsive": true,
        "lengthChange": true,
        "autoWidth": false,
        "buttons": [{
            extend: "excel",
            text: "Excel",
            filename: "All_User",
            exportOptions: {
                columns: [0, 1, 2, 3, 4, 5, 6, 8, 9]
            }
        }, ],
        columnDefs: [{
            targets: [1, 2, 5, 9],
            visible: false
        }, ],
    }).buttons().container().appendTo('#example1_wrapper .col-md-6:eq(0)');
</script>

@endsection
