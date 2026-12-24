<?php

namespace App\Http\Controllers\Location;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Warehouse;
use App\Models\Region;
use Carbon\Carbon;

class WarehouseController extends Controller
{
    public function AllWarehouse()
    {

        $allwarehouse = Warehouse::all();
        return view('admin.location.all_warehouse', compact('allwarehouse'));
    } //End Method

    public function AddWarehouse()
    {

        $region = Region::orderBy('name', 'ASC')->get();
        return view('admin.location.warehouse', compact('region'));
    } //End Method

    public function StoreWarehouse(Request $request)
    {


        $request->validate([
            'name' => 'required',
        ], [

            'name.required' => 'Warehouses is Required',
        ]);


        Warehouse::insert([
            'region_id' => $request->region_id,
            'name' => $request->name,
            'wh_slug'   => \Illuminate\Support\Str::slug($request->name),
            'created_at' => Carbon::now(),
        ]);

        $notification = array(
            'message' => 'Warehouse Inserted  Successfully',
            'alert-type' => 'success'
        );

        return redirect()->route('all.warehouse')->with($notification);
    } //End Method

    public function EditWarehouse($id)
    {
        $warehouses = Warehouse::findOrFail($id);
        $region = Region::orderBy('name', 'ASC')->get();
        return view('admin.location.warehouse_edit', compact('warehouses', 'region'));
    } //End Method

    public function UpdateWarehouse(Request $request)
    {
        $region_id = $request->id;

        $request->validate([
            'name' => 'required',
        ], [

            'name.required' => 'Warehouses is Required',
        ]);

        Warehouse::findorFail($region_id)->update([
            'region_id' => $request->region_id,
            'name' => $request->name,
        ]);

        $notification = array(
            'message' => 'Warehouses Updated  Successfully',
            'alert-type' => 'success'
        );

        return redirect()->route('all.warehouse')->with($notification);
    } //End Method

    public function DeleteWarehouse($id){
        Warehouse::findOrFail($id)->delete();

        $notification = array(
            'message' => 'Warehouse Deleted Successfully',
            'alert-type' => 'success'
        );

        return redirect()->back()->with($notification);
    }//End Method

    public function GetWarehouse($region_id){
        $subloc= Warehouse::where('region_id',$region_id)->orderBy('name', 'ASC')->get();
        return json_encode($subloc);
    
    }
}
