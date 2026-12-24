<div class="vertical-menu">

    <div data-simplebar class="h-100">

        <!--- Sidemenu -->
        <div id="sidebar-menu">
            <!-- Left Menu Start -->
            <ul class="metismenu list-unstyled" id="side-menu">
                <li class="menu-title">Menu</li>

                <li>
                    <a href="{{route('dashboard')}}" class="waves-effect">
                        <i class="ri-dashboard-line"></i><span class="badge rounded-pill bg-success float-end"></span>
                        <span>Dashboard</span>
                    </a>
                </li>

                <li>
                    <a href="{{ route('current.status') }}" class="waves-effect">
                        <i class="ri-camera-line"></i>
                        <span>Current Status</span>
                    </a>
                </li>

                <li>
                    <a href="{{ route('reports.recording') }}" class="waves-effect">
                        <i class="ri-video-line"></i>
                        <span>Recording Report</span>
                    </a>
                </li>

                <li>
                    <a href="javascript: void(0);" class="has-arrow waves-effect">
                        <i class="ri-mail-send-line"></i>
                        <span>Live Stream </span>
                    </a>
                    <ul class="sub-menu" aria-expanded="false">
                        <li><a href="{{ route('all.live_stream') }}">All Live Stream</a></li>
                        <li><a href="{{ route('add.live_stream') }}">Add Live Stream</a></li>
                    </ul>
                </li>

                {{-- ✅ Camera Report --}}
                <!-- <li>
                    <a href="{{ route('reports.camera') }}" class="waves-effect">
                        <i class="ri-camera-line"></i>
                        <span>Camera Report</span>
                    </a>
                </li> -->

                 <li>
                    <a href="{{ route('reports.monthly') }}" class="waves-effect">
                        <i class="ri-calendar-line"></i>
                        <span>Monthly Report</span>
                    </a>
                </li>

                <li class="menu-title">Settings</li>

                <li>
                    <a href="javascript: void(0);" class="has-arrow waves-effect">
                        <i class="ri-file-user-fill"></i>
                        <span>WareHouse</span>
                    </a>
                    <ul class="sub-menu" aria-expanded="false">
                        <li><a href="{{ route('all.warehouse') }}">All WareHouse</a></li>
                        <li><a href="{{ route('add.warehouse') }}">Add WareHouse</a></li>
                    </ul>
                </li>

                <li>
                    <a href="javascript: void(0);" class="has-arrow waves-effect">
                        <i class="ri-map-pin-line"></i>
                        <span>Region</span>
                    </a>
                    <ul class="sub-menu" aria-expanded="false">
                        <li><a href="{{ route('all.region') }}">All Region</a></li>
                        <li><a href="{{ route('add.region') }}">Add Region</a></li>
                    </ul>
                </li>

                <li>
                    <a href="javascript: void(0);" class="has-arrow waves-effect">
                        <i class="ri-file-user-fill"></i>
                        <span>User</span>
                    </a>
                    <ul class="sub-menu" aria-expanded="false">
                        <li><a href="{{ route('all.user') }}">All User</a></li>
                        <li><a href="{{ route('add.user') }}">Add User</a></li>
                    </ul>
                </li>

                <li>
                    <a href="javascript: void(0);" class="has-arrow waves-effect">
                        <i class="ri-map-pin-line"></i>
                        <span>Role and Permission</span>
                    </a>
                    <ul class="sub-menu" aria-expanded="false">
                        <li><a href="{{ route('all.permission') }}">All Permission</a></li>
                        <li><a href="{{ route('all.roles') }}">All Roles</a></li>
                        <li><a href="{{ route('add.roles.permission') }}">Roles In Permission</a></li>
                        <li><a href="{{ route('all.roles.permission') }}">All Roles In Permission</a></li>
                    </ul>
                </li>

            </ul>
        </div>
        <!-- Sidebar -->
    </div>
</div>
