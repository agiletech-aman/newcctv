<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Frontend\IndexController;
use App\Http\Controllers\Location\RegionController;
use App\Http\Controllers\Location\WarehouseController;
use App\Http\Controllers\LiveStreamController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\CameraReportController;
use App\Http\Controllers\CurrentCameraStatusController;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

require __DIR__ . '/auth.php';

// ─── Dashboard — SuperAdmin only ───────────────────────────────────────────────
Route::middleware(['auth'])->group(function () {

    Route::get('/dashboard', [AdminController::class, 'index'])->name('dashboard');
    Route::get('/live-stream/camera-details', [LiveStreamController::class, 'cameraDetails'])
    ->name('live_stream.camera.details');

    Route::controller(AdminController::class)->group(function () {
        Route::get('/admin/logout', 'destroy')->name('admin.logout');
        Route::get('/admin/profile', 'Profile')->name('admin.profile');
        Route::get('/edit/profile', 'EditProfile')->name('edit.profile');
        Route::post('/store/profile', 'StoreProfile')->name('store.profile');
        Route::get('/change/password', 'ChangePassword')->name('change.password');
        Route::post('/update/password', 'UpdatePassword')->name('update.password');
        Route::get('/all/user', 'AllUser')->name('all.user');
        Route::get('/add/user', 'AddUser')->name('add.user');
        Route::post('/store/user', 'StoreUser')->name('store.user');
        Route::get('/edit/user/{id}', 'EditUser')->name('edit.user');
        Route::post('/update/user', 'UpdateUser')->name('update.user');
        Route::get('/delete/user/{id}', 'DeleteUser')->name('delete.user');
        Route::get('/inactive/user/{id}', 'InactiveUser')->name('inactive.user');
        Route::get('/active/user/{id}', 'ActiveUser')->name('active.user');
        Route::get('/get/user', 'GetUser')->name('get.user');
        Route::get('/get/warehouse', 'GetWarehouse')->name('get.warehouse');
        Route::get('/user/passord/{id}', 'Viewchangepass')->name('user.passwordget');
        Route::post('/update/user/password', 'ChangeUserPassword')->name('updateuser.password');
    });

    Route::controller(LiveStreamController::class)->group(function () {
        Route::get('/all/live_stream', 'AllLiveStream')->name('all.live_stream');
        Route::post('/import-live-streams', 'import')->name('import.live.streams');
        Route::get('/add/live_stream', 'AddLiveStream')->name('add.live_stream');
        Route::post('/store/live_stream', 'StoreLiveStream')->name('store.live_stream');
        Route::get('/edit/live_stream/{id}', 'ViewEditLiveStream')->name('edit.live_stream');
        Route::post('/update/live_stream/{id}', 'UpdateLiveStream')->name('update.live_stream');
        Route::get('/delete/live_stream/{id}', 'DeleteLiveStream')->name('delete.live_stream');
    });

    Route::controller(WarehouseController::class)->group(function () {
        Route::get('add/warehouse', 'AddWarehouse')->name('add.warehouse');
        Route::post('store/warehouse', 'StoreWarehouse')->name('store.warehouse');
        Route::get('all/warehouse', 'AllWarehouse')->name('all.warehouse');
        Route::get('/edit/warehouse/{id}', 'EditWarehouse')->name('edit.warehouse');
        Route::post('/update/warehouse', 'UpdateWarehouse')->name('update.warehouse');
        Route::get('/delete/warehouse/{id}', 'DeleteWarehouse')->name('delete.warehouse');
        Route::get('/warehouse/ajax/{warehouse_id}', 'GetWarehouse');
    });

    Route::controller(RegionController::class)->group(function () {
        Route::get('all/region', 'AllRegion')->name('all.region');
        Route::get('add/region', 'AddRegion')->name('add.region');
        Route::post('store/region', 'StoreRegion')->name('store.region');
        Route::get('/edit/region/{id}', 'EditRegion')->name('edit.region');
        Route::post('/update/region', 'UpdateRegion')->name('update.region');
        Route::get('/delete/region/{id}', 'DeleteRegion')->name('delete.region');
    });

    Route::controller(RoleController::class)->group(function () {
        Route::get('/all/permission', 'AllPermission')->name('all.permission');
        Route::get('/add/permission', 'AddPermission')->name('add.permission');
        Route::post('/store/permission', 'StorePermission')->name('store.permission');
        Route::get('/edit/permission/{id}', 'EditPermission')->name('edit.permission');
        Route::post('/update/permission', 'UpdatePermission')->name('update.permission');
        Route::get('/delete/permission/{id}', 'DeletePermission')->name('delete.permission');
        Route::get('/all/roles', 'AllRoles')->name('all.roles');
        Route::get('/add/roles', 'AddRoles')->name('add.roles');
        Route::post('/store/roles', 'StoreRoles')->name('store.roles');
        Route::get('/edit/roles/{id}', 'EditRoles')->name('edit.roles');
        Route::post('/update/roles', 'UpdateRoles')->name('update.roles');
        Route::get('/delete/roles/{id}', 'DeleteRoles')->name('delete.roles');
        Route::get('/add/roles/permission', 'AddRolesPermission')->name('add.roles.permission');
        Route::get('/all/roles/permission', 'AllRolesPermission')->name('all.roles.permission');
        Route::post('/role/permission/store', 'RolePermissionStore')->name('role.permission.store');
        Route::get('/admin/edit/roles/{id}', 'AdminEditRoles')->name('admin.edit.roles');
        Route::get('/admin/delete/roles/{id}', 'AdminDeleteRoles')->name('admin.delete.roles');
        Route::post('/role/permission/update/{id}', 'RolePermissionUpdate')->name('role.permission.update');
    });

    // ─── Frontend Routes (all authenticated users) ─────────────────────────────
    Route::controller(IndexController::class)->group(function () {
        Route::get('/', 'AllRegion')->name('cwc.region');
        Route::get('/warehouse/{slug}', 'AllWarehouse')->name('cwc.warehouse');
        Route::get('/links/{slug}', 'AllLinks')->name('cwc.links');
        Route::get('/live/{slug}', 'AllLive')->name('cwc.live');
        Route::get('/stream/{id}/{channel}', 'show')->name('stream.view');
    });
    Route::get('/reports/camera',        [CameraReportController::class, 'show'])->name('reports.camera');
    Route::get('/reports/monthly',       [CameraReportController::class, 'show'])->name('reports.monthly');
    Route::get('/reports/camera/export', [CameraReportController::class, 'export'])->name('reports.camera.export');
    Route::get('/reports/monthly/export',[CameraReportController::class, 'exportMonthly'])->name('reports.monthly.export');
    Route::get('/current-status', [CurrentCameraStatusController::class, 'show'])->name('current.status');
    Route::get('/reports/recording', [\App\Http\Controllers\RecordingReportController::class, 'show'])->name('reports.recording');
    Route::get('/reports/recording/export', [\App\Http\Controllers\RecordingReportController::class, 'export'])->name('reports.recording.export');
    Route::get('/reports/recording/sync-status', [\App\Http\Controllers\RecordingReportController::class, 'syncStatus'])->name('reports.recording.status');
    Route::post('/reports/recording/resync', [\App\Http\Controllers\RecordingReportController::class, 'resync'])->name('reports.recording.resync');
    Route::post('/reports/recording/stop', [\App\Http\Controllers\RecordingReportController::class, 'stop'])->name('reports.recording.stop');
    Route::get('/current-status/export', [CurrentCameraStatusController::class, 'export'])->name('current.status.export');
});

Route::get('/sso-login', function (Request $request) {
    $token = $request->query('token');
    if (!$token || !str_contains($token, '.')) abort(403, 'Missing token');

    [$b64, $sig] = explode('.', $token, 2);
    $expected = hash_hmac('sha256', $b64, config('services.sso.secret'));
    if (!hash_equals($expected, $sig)) abort(403, 'Bad signature');

    $payload = json_decode(base64_decode($b64), true);
    if (!$payload || $payload['exp'] < time()) abort(403, 'Token expired');

    $user = User::where('email', $payload['email'])->first();
    if (!$user) abort(403, 'User not found');

    Auth::login($user);
    $request->session()->regenerate();

    $user = Auth::user()->load(['region', 'warehouse']);

    return redirect()
        ->route($user->landingRoute(), $user->landingRouteParams())
        ->with(['message' => 'SSO Login Successfully', 'alert-type' => 'success']);
});