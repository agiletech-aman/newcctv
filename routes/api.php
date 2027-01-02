<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CameraStatsController;
use App\Http\Controllers\Api\CameraStatusApiController;

Route::prefix('v1/cameras')->group(function () {
    Route::get('/summary',       [CameraStatusApiController::class, 'summary']);
    Route::get('/summary-max',   [CameraStatusApiController::class, 'summaryMax']);
    Route::get('/dysfunctional',       [CameraStatusApiController::class, 'dysfunctional']);
    Route::get('/by-region',     [CameraStatusApiController::class, 'byRegion']);
    Route::get('/by-warehouse',  [CameraStatusApiController::class, 'byWarehouse']);
    Route::get('/by-warehouse-max', [CameraStatusApiController::class, 'byWarehouseMax']);
    Route::get('/alerts',        [CameraStatusApiController::class, 'alerts']);
    Route::get('/all',           [CameraStatusApiController::class, 'all']);
    Route::get('/by-nvr-type',        [CameraStatusApiController::class, 'byNvrType']);

    Route::get('/search/region',      [CameraStatusApiController::class, 'searchByRegion']);
    Route::get('/search/warehouse',   [CameraStatusApiController::class, 'searchByWarehouse']);

    Route::get('/by-warehouse-grouped',     [CameraStatusApiController::class, 'byWarehouseGrouped']);
    Route::get('/search/warehouse-grouped', [CameraStatusApiController::class, 'searchByWarehouseGrouped']);
    // routes/api.php
    Route::get('/by-region-grouped',        [CameraStatusApiController::class, 'byRegionGrouped']);
    Route::get('/search/region-grouped',    [CameraStatusApiController::class, 'searchByRegionGrouped']);
    
    Route::get('/history/{nvr_id}',    [CameraStatusApiController::class, 'history']);
});

Route::get('/warehouse/{uuid}/cameras', [CameraStatusApiController::class, 'camerasByWarehouseUuid']);
Route::prefix('cameras')->group(function () {
    Route::get('/stats',              [CameraStatsController::class, 'stats']);
    Route::get('/nvr/{nvr}/detail',   [CameraStatsController::class, 'nvrCameras']);
});
Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});
