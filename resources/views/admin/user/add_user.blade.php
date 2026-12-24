@extends('admin.admin_master')
@section('admin')

<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>

<div class="page-content">
    <div class="container-fluid">

        <!-- start page title -->
        <div class="row">
            <div class="col-12">
                <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                    <h4 class="mb-sm-0">User</h4>

                    <div class="page-title-right">
                       
                        <a href="{{ route('all.user') }}" class="btn btn-info">View All User</a>
                       
                    </div>

                </div>
            </div>
        </div>
        <!-- end page title -->

        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">

                        <h4 class="card-title">Add User</h4><br><br>
                        <form method="POST" action="{{ route('store.user') }}" enctype="multipart/form-data">
                            @csrf

                            <div class="row mb-3">
                                <label for="name" class="col-sm-2 col-form-label">Name</label>
                                <div class="col-sm-10">
                                    <input class="form-control" required type="text" placeholder="Name" name="name" id="name" value="">
                                </div>
                            </div>
                            <!-- end row -->

                            <div class="row mb-3">
                                <label for="username" class="col-sm-2 col-form-label">Username</label>
                                <div class="col-sm-10">
                                    <input class="form-control" required type="text" placeholder="Username" name="username" id="username" value="">
                                    @error('username')
                                    <span class="text-danger">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <!-- end row -->

                            <div class="row mb-3">
                                <label for="email" class="col-sm-2 col-form-label">Email</label>
                                <div class="col-sm-10">
                                    <input class="form-control" required type="email" placeholder="Email" name="email" id="email" value="">
                                    @error('email')
                                    <span class="text-danger">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                            <!-- end row -->
                            <div class="row mb-3">
                                <label for="phone" class="col-sm-2 col-form-label">Phone</label>
                                <div class="col-sm-10">
                                    <input class="form-control" required type="text" placeholder="Phone" name="phone" id="phone" value="">
                                </div>
                            </div>
                            <!-- end row -->
                            <div class="row mb-3">
                                <label for="region_id" class="col-sm-2 col-form-label">Region</label>
                                <div class="col-sm-10">
                                    <select class="form-select" required name="region_id" id="region_id">

                                        <option value="">Select Region</option>
                                        @foreach($regions as $region)
                                        <option value="{{ $region->id }}">{{ $region->name }}</option>
                                        @endforeach

                                    </select>
                                </div>
                            </div>
                            <!-- end row -->

                            <div class="row mb-3">
                                <label for="warehouse_id" class="col-sm-2 col-form-label">Warehouse</label>
                                <div class="col-sm-10">
                                    <select class="form-select" required name="warehouse_id" id="warehouse_id">

                                        <option value="">Select Warehouse</option>

                                    </select>
                                </div>
                            </div>
                            <!-- end row -->
                            <div class="row mb-3">
                                <label for="password" class="col-sm-2 col-form-label">Password</label>
                                <div class="col-sm-10">
                                    <input class="form-control" required type="password" placeholder="Password" name="password" id="password" value="">
                                </div>
                            </div>
                            <!-- end row -->


                            <div class="row mb-3">
                                <label for="roles" class="col-sm-2 col-form-label">Assign Roles</label>
                                <div class="col-sm-10">
                                    <select class="form-select" required name="roles" id="roles">

                                        <option value="">Select One Role</option>
                                        @foreach($roles as $role)
                                        <option value="{{ $role->id }}">{{ $role->name }}</option>
                                        @endforeach

                                    </select>
                                </div>
                            </div>
                            <!-- end row -->

                            <input type="submit" class="btn btn-info waves-effect waves-light" value="Add User">

                        </form>

                    </div>
                </div>
            </div>


        </div>
    </div>
</div>
<script>
    $(document).ready(function(){
        $('select[name="region_id"]').on('change', function(){
            var region_id = $(this).val();
           
            if(region_id){
                $.ajax({
                    url: "{{ url('/warehouse/ajax') }}/"+region_id, 
                    type: "GET",
                    dataType: "json",
                    success: function(data){
                        $('select[name="warehouse_id"]').html('');
                        var d = $('select[name="warehouse_id"]').empty();
                        $.each(data, function(key,value){
                            $('select[name="warehouse_id"]').append('<option value="'+value.id+'">'+value.name +'</option>' )
                        });
                    },

                });
            }else{
                alert('danger');
            }
        });
    });
</script>
@endsection