<?php

namespace App\Http\Controllers\Location;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Region;
use App\Models\Warehouse;
use Carbon\Carbon;

class RegionController extends Controller
{
    public function AddRegion()
    {

        return view('admin.location.region');
    } // End Method

    public function StoreRegion(Request $request)
    {

        $name = $request->name;
        Region::insert([
            'name' => $name,
            'ro_slug' => \Illuminate\Support\Str::slug($request->name),
            'created_at' => Carbon::now(),
        ]);
        $notification = array(
            'message' => 'Region Inserted Successfully',
            'alert-type' => 'success'
        );

        return redirect()->route('all.region')->with($notification);
    } // End Method

    public function AllRegion()
    {

        $allregion = Region::all();

        return view('admin.location.all_region', compact('allregion'));
    } // End Method


    public function EditRegion($id)
    {  
        $region = Region::findOrFail($id);
        return view('admin.location.edit_region', compact('region'));

    } // End Method

    public function UpdateRegion(Request $request)
    {
        $region_id = $request->id;
        Region::findorFail($region_id)->update([
            'name' => $request->name,
        ]);

       
        $notification = array(
            'message' => 'Region/Zone Updated Successfully',
            'alert-type' => 'success'
        );

        return redirect()->route('all.region')->with($notification);
        
    } // End Method

    public function DeleteRegion($id)
    {
        Region::findOrFail($id)->delete();

        $notification = array(
            'message' => 'Region Deleted Successfully',
            'alert-type' => 'success'
        );

        return redirect()->route('all.region')->with($notification);
        
    } // End Method

    

}
