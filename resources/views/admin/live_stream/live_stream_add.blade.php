@extends('admin.admin_master')
@section('admin')
<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>

<div class="page-content">
    <div class="container-fluid">

        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">

                        <h4 class="card-title">Add Live Stream </h4><br>

                        <form method="post" action="{{ route('store.live_stream') }}">
                            @csrf



                            @if($errors->any())
                            <div class="alert alert-danger">
                                <ul>
                                    @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                            @endif

                            <div class="row mb-3">
                                <label for="ro_name" class="col-sm-2 col-form-label">Region</label>
                                <div class="col-sm-10">
                                    <input name="ro_name" class="form-control" type="text" id="ro_name" required>
                                </div>
                            </div>

                            <div class="row mb-3">
                                <label for="wh_name" class="col-sm-2 col-form-label">Warehouse</label>
                                <div class="col-sm-10">
                                    <input name="wh_name" class="form-control" type="text" id="wh_name" required>
                                </div>
                            </div>


                            <div id="dynamic-rows">
                                <div class="row">
                                    <div class="col-sm-12 mb-3">
                                        <button class="btn btn-primary add-row">Add</button>
                                    </div>
                                    <div class="col-sm-4 mb-3">
                                        <label for="nvr_dvr">NVR/DVR</label>
                                        <select class="form-control" name="nvr_dvr[]" id="nvr_dvr" required>
                                            <option value="" hidden>Select</option>
                                            <option value="DVR">DVR</option>
                                            <option value="NVR">NVR</option>
                                        </select>
                                    </div>
                                    <div class="col-sm-4 mb-3">
                                        <label for="username">Username</label>
                                        <input name="username[]" class="form-control" type="text" id="username" required>
                                    </div>
                                    <div class="col-sm-4 mb-3">
                                        <label for="password">Password</label>
                                        <input name="password[]" class="form-control" type="text" id="password" required>
                                    </div>
                                    <div class="col-sm-4 mb-3">
                                        <label for="static_ip">Static IP</label>
                                        <input name="static_ip[]" class="form-control" type="text" id="static_ip" required>
                                    </div>
                                    <div class="col-sm-4 mb-3">
                                        <label for="port">Port</label>
                                        <input name="port[]" class="form-control" type="text" id="port" required>
                                    </div>
                                    <div class="col-sm-4 mb-3">
                                        <label for="channel">No. of Channels</label>
                                        <input name="channel[]" class="form-control" type="number" min="1" id="channel" required>
                                    </div>
                                </div>
                            </div>

                            <input type="submit" class="btn btn-info waves-effect waves-light" value="Submit">
                        </form>

                    </div>
                </div>
            </div> <!-- end col -->
        </div>

    </div>
</div>

<script>
    $(document).ready(function() {
        // Function to add a new row
        $(document).on('click', '.add-row', function(e) {
            e.preventDefault();

            // Clone the first row and remove existing values
            let newRow = $('#dynamic-rows .row:first').clone();
            newRow.find('input, select').val(''); // Reset input values

            // Replace Add button with Remove button in the new row
            newRow.find('.add-row')
                .removeClass('add-row btn-primary')
                .addClass('remove-row btn-danger')
                .text('Remove');

            // Append the new row to the container
            $('#dynamic-rows').append(newRow);
        });

        // Function to remove a row
        $(document).on('click', '.remove-row', function(e) {
            e.preventDefault();
            $(this).closest('.row').remove();
        });
    });
</script>
@endsection