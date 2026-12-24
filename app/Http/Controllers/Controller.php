<?php

namespace App\Http\Controllers;

use App\Models\LiveStream;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;

use Illuminate\Support\Facades\DB;

class Controller extends BaseController
{

    public function index()
    {
        $regionCount = LiveStream::select('live_streams.*')
        ->join(
            DB::raw('(
                SELECT ro_name, MAX(id) as latest_id 
                FROM live_streams 
                GROUP BY ro_name
            ) as latest'),
            function ($join) {
                $join->on('live_streams.id', '=', 'latest.latest_id');
            }
        )
        ->count();
        $warehouseCount = LiveStream::select('live_streams.*')
        ->join(
            DB::raw('(
                SELECT wh_name, MAX(id) as latest_id 
                FROM live_streams 
                GROUP BY wh_name
            ) as latest'),
            function ($join) {
                $join->on('live_streams.id', '=', 'latest.latest_id');
            }
        )
        ->count();

        return view('admin.index', compact('regionCount', 'warehouseCount'));
    }
}
