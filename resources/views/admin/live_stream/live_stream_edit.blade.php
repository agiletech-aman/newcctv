@extends('admin.admin_master')
@section('admin')
<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>

<div class="page-content">
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <h4 class="card-title">Edit NVR/DVR</h4><br>

                        <form method="post" action="{{ route('update.live_stream', $live_stream->id) }}">
                            @csrf
                            <input type="hidden" name="region_id">
                            <input type="hidden" name="warehouse_id">
                            <div class="row mb-3">
                                <label for="region_id" class="col-sm-2 col-form-label">Region</label>
                                <div class="col-sm-10">
                                <input name="ro_name" class="form-control" type="text" id="ro_name" required value="{{ $live_stream->ro_name }}">
                                    @error('region_id')
                                    <span class="text-danger"> {{ $message }} </span>
                                    @enderror
                                </div>
                            </div>


                            <div class="row mb-3">
                                <label for="warehouse_id" class="col-sm-2 col-form-label">Warehouse</label>
                                <div class="col-sm-10">
                                    <input name="wh_name" class="form-control" type="text" id="wh_name" required value="{{ $live_stream->wh_name }}">
                                    @error('wh_name')
                                    <span class="text-danger"> {{ $message }} </span>
                                    @enderror
                                </div>
                            </div>

                            <div class="row mb-3">
                                <label for="nvr_dvr" class="col-sm-2 col-form-label">NVR/DVR</label>
                                <div class="col-sm-10">
                                    <select class="form-control" name="nvr_dvr" id="nvr_dvr" required>
                                        <option value="" hidden>Select</option>
                                        <option value="DVR" {{ ($live_stream->nvr_dvr=="DVR") ? "selected" : "" }}>DVR</option>
                                        <option value="NVR" {{ ($live_stream->nvr_dvr=="NVR") ? "selected" : "" }}>NVR</option>
                                    </select>
                                </div>
                            </div>

                            <div class="row mb-3">
                                <label for="username" class="col-sm-2 col-form-label"> Username</label>
                                <div class="col-sm-10">
                                    <input name="username" class="form-control" type="text" id="username"  value="{{ $live_stream->username }}">
                                </div>
                            </div>
                            <div class="row mb-3">
                                <label for="password" class="col-sm-2 col-form-label"> Password</label>
                                <div class="col-sm-10">
                                    <input name="password" class="form-control" type="text" id="password"  value="{{ $live_stream->password }}">
                                </div>
                            </div>
                            <div class="row mb-3">
                                <label for="static_ip" class="col-sm-2 col-form-label"> Static IP</label>
                                <div class="col-sm-10">
                                    <input name="static_ip" class="form-control" type="text" id="static_ip"  value="{{ $live_stream->static_ip }}">
                                </div>
                            </div>
                            <div class="row mb-3">
                                <label for="port" class="col-sm-2 col-form-label"> Port</label>
                                <div class="col-sm-10">
                                    <input name="port" class="form-control" type="text" id="port"  value="{{ $live_stream->port }}">
                                </div>
                            </div>

                            <div class="row mb-3">
                                <label for="channel" class="col-sm-2 col-form-label"> No. of Channel</label>
                                <div class="col-sm-10">
                                    <input name="channel" class="form-control" type="number" min="1" id="channel"  value="{{ $live_stream->channel }}">
                                </div>
                            </div>

                            <input type="submit" class="btn btn-info waves-effect waves-light" value="Update NVR/DVR">
                        </form>

                    </div>
                </div>
            </div> <!-- end col -->
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Add more link fields
        const addMoreLinksButton = document.getElementById('add-more-links');
        const linkFieldsContainer = document.getElementById('link-fields');

        if (addMoreLinksButton && linkFieldsContainer) {
            addMoreLinksButton.addEventListener('click', function() {
                const newLinkField = document.createElement('div');
                newLinkField.className = 'input-group mb-2';
                newLinkField.innerHTML = `
                    <input name="links[]" class="form-control" type="url" placeholder="Enter new link" required>
                    <button type="button" class="btn btn-danger remove-link">x</button>
                `;
                linkFieldsContainer.appendChild(newLinkField);

                // Add event listener for the remove button
                newLinkField.querySelector('.remove-link').addEventListener('click', function() {
                    linkFieldsContainer.removeChild(newLinkField);
                });
            });
        }

        // Add event listeners for existing remove buttons
        document.querySelectorAll('.remove-link').forEach(button => {
            button.addEventListener('click', function() {
                const linkField = button.parentElement;
                linkFieldsContainer.removeChild(linkField);
            });
        });
    });
</script>
@endsection