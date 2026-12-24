<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use App\Models\Region;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use App\Models\LiveStream;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
   public function index()
{
    // Non-SuperAdmin users get redirected to their landing page
    if ($redirect = $this->redirectNonAdmin()) return $redirect;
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

public function AllUser()
{
   if ($redirect = $this->redirectNonAdmin()) return $redirect;
    $alluser = User::latest()->get();
    return view('admin.user.all_user', compact('alluser'));
}

    public function destroy(Request $request)
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();
        $notification = array(
            'message' => 'User Logout Successfully',
            'alert-type' => 'success'
        );

        return redirect('/login')->with($notification);
    }    //End Method

    public function Profile()
    {
        $id = Auth::user()->id;
        $adminData = User::find($id);
        return view('admin.admin_profile_view', compact('adminData'));
    }    //End Method

    public function EditProfile()
    {

        $id = Auth::user()->id;
        $editData = User::find($id);
        return view('admin.admin_profile_edit', compact('editData'));
    } //End Method

    public function StoreProfile(Request $request)
    {
        $id = Auth::user()->id;
        $data = User::find($id);
        $data->name = $request->name;
        $data->email = $request->email;
        $data->username = $request->username;

        if ($request->file('profile_image')) {
            $file = $request->file('profile_image');

            $filename = date('YmdHi') . $file->getClientOriginalName();
            $file->move(public_path('upload/admin_images'), $filename);
            $data['profile_image'] = $filename;
        }
        $data->save();

        $notification = array(
            'message' => 'Admin Profile Update Successfully',
            'alert-type' => 'info'
        );
        return redirect()->route('admin.profile')->with($notification);
    } //End Method  

    public function ChangePassword()
    {
        return view('admin.admin_change_password');
    } //End Method 

    public function UpdatePassword(Request $request)
    {
        $validateData = $request->validate([
            'oldpassword' => 'required',
            'newpassword' => 'required',
            'confirm_password' => 'required|same:newpassword',
        ]);

        $hashedPassword = Auth::user()->password;
        if (Hash::check($request->oldpassword, $hashedPassword)) {
            $users = User::find(Auth::id());
            $users->password = bcrypt($request->newpassword);
            $users->save();

            session()->flash('message', 'Password Updated Successfully');
            return redirect()->back();
        } else {
            session()->flash('message', 'Old Password is not match');

            return redirect()->back();
        }
    } //End Method 
    


    public function AddUser()
    {
        $uid = Auth::user()->id;
        $userid = User::findOrFail($uid);

        $regions = Region::all();

        $roles = Role::all();


        return view('admin.user.add_user', compact('roles', 'regions'));
    } // End Method

    public function StoreUser(Request $request)
    {
        $warehouse = Warehouse::find($request->warehouse_id);
        $request->merge([
            'unique_name' => $warehouse
                ? User::uniqueNameFromWarehouse($warehouse->name)
                : '',
        ]);

        $request->validate([
            'username' => ['required', 'string', 'lowercase', 'max:255', 'unique:' . User::class],
            'unique_name' => ['required', 'string', 'lowercase', 'alpha_num:ascii', 'max:255', 'unique:' . User::class],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
        ]);
        $user = new User();

        $user->name = $request->name;
        $user->username = $request->username;
        $user->unique_name = $request->unique_name;
        $user->email = $request->email;
        $user->phone = $request->phone;
        $user->warehouse_id = $request->warehouse_id;
        $user->region_id = $request->region_id;
        $user->password = Hash::make($request->password);
        $user->status = 'inactive';
        $user->save();


        if ($request->roles) {
            $user->assignRole(intval($request->roles));
        }



        $notification = array(
            'message' => 'User Added Successfully',
            'alert-type' => 'success'
        );

        return redirect()->route('all.user')->with($notification);
    } // End Method

    public function EditUser($id)
    {
        $warehouses = Warehouse::all();
        $regions = Region::all();
        $roles = Role::all();
        $user = User::findOrFail($id);
        return view('admin.user.edit_user', compact('user', 'roles', 'warehouses', 'regions'));
    } // End Method

    public function UpdateUser(Request $request)
    {
        $user_id = $request->id;

        $user = User::findOrFail($user_id);
        $warehouse = Warehouse::find($request->warehouse_id);
        $request->merge([
            'unique_name' => $warehouse
                ? User::uniqueNameFromWarehouse($warehouse->name)
                : '',
        ]);

        $request->validate([
            'username' => ['required', 'string', 'lowercase', 'max:255', Rule::unique('users')->ignore($user)],
            'unique_name' => ['required', 'string', 'lowercase', 'alpha_num:ascii', 'max:255', Rule::unique('users')->ignore($user)],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
        ]);

        $user->name = $request->name;
        $user->username = $request->username;
        $user->unique_name = $request->unique_name;
        $user->email = $request->email;
        $user->phone = $request->phone;
        $user->warehouse_id = $request->warehouse_id;
        $user->region_id = $request->region_id;
        $user->status = 'inactive';
        $user->save();

        $user->roles()->detach();
        if ($request->roles) {
            $user->assignRole(intval($request->roles));
        }

        $notification = array(
            'message' => 'User Updated Successfully',
            'alert-type' => 'success'
        );

        return redirect()->route('all.user')->with($notification);
    } // End Method

    public function DeleteUser($id)
    {
        $user = User::findOrFail($id);

        if (!is_null($user)) {
            $user->delete();
        }

        $notification = array(
            'message' => 'User Deleted Successfully',
            'alert-type' => 'success'
        );

        return redirect()->back()->with($notification);
    } // End Method


    public function InactiveUser($id)
    {
        User::findOrFail($id)->update(['status' => 'inactive']);

        $notification = array(
            'message' => 'User Inactive Successfully',
            'alert-type' => 'success',
        );

        return redirect()->back()->with($notification);
    } //End Method

    public function ActiveUser($id)
    {
        User::findOrFail($id)->update(['status' => 'active']);

        $notification = array(
            'message' => 'User Active Successfully',
            'alert-type' => 'success',
        );

        return redirect()->back()->with($notification);
    } //End Method

    public function GetUser(Request $request)
    {
        $region_id = $request->input('region_id');
        $warehouse_users = User::whereIn('region_id', $region_id)->get();

        $response = [
            'warehouse_users' => ''
        ];

        foreach ($warehouse_users as $user) {
            $response['warehouse_users'] .= "<option value='{$user->id}'>{$user->name}</option>";
        }



        return json_encode($response);
    }
    public function GetWarehouse(Request $request)
    {
        $region_id = $request->input('region_id');
        $warehouse_users = User::where('region_id', $region_id)->get();

        $response = [
            'warehouse_users' => '<option value=""></option>'
        ];

        foreach ($warehouse_users as $user) {
            $response['warehouse_users'] .= "<option value='{$user->id}'>{$user->name}</option>";
        }



        return json_encode($response);
    }

    public function Viewchangepass($id)
    {

        $user = User::findOrFail($id);
        return view('admin.user.change_password', compact('user'));
    } // End Method

    public function ChangeUserPassword(Request $request)
    {
        $request->validate([
            'password' => ['required', 'confirmed'],
        ]);

        $user = User::findOrFail($request->input('id'));


        $user->password = Hash::make($request->password);
        $user->save();

        return redirect()->route('all.user')->with([
            'message' => 'Password changed successfully!',
            'alert-type' => 'success',
        ]);
    }

    // Create a reusable private method at the bottom of AdminController
private function redirectNonAdmin()
{
    if (!Auth::user()->hasRole('SuperAdmin')) {
        $user = Auth::user()->load(['region', 'warehouse']);
        return redirect()->route($user->landingRoute(), $user->landingRouteParams());
    }
    return null;
}
}
