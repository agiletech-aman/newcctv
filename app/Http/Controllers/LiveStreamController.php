<?php

namespace App\Http\Controllers;

use App\Imports\LiveStreamImport;
use App\Models\LiveStream;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;


class LiveStreamController extends Controller
{
    public function AllLiveStream(Request $request)
    {
        $live_stream = LiveStream::latest()->get();
        return view('admin.live_stream.live_stream_all', compact('live_stream'));
    }

    public function import(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,csv',
        ]);

        $import = new LiveStreamImport();

        // Perform the import
        Excel::import($import, $request->file('excel_file'));

        if (!empty($import->errors)) {
            return redirect()->back()->withErrors($import->errors);
        }

        if (!empty($import->updatedItems)) {
            return redirect()->back()->with('message', 'Some items were skipped: ' . implode(', ', $import->updatedItems));
        }

        return redirect()->back()->with('message', 'Live streams imported successfully!');
    } // End Method
    
public function cameraDetails(Request $request)
{
    $liveStreamId = $request->live_stream_id;

    $cameras = DB::table('camera_details')
        ->where('live_stream_id', $liveStreamId)
        ->orderBy('channel_no')
        ->select([
            'channel_no',
            'camera_name',
            'device_ip',
            'last_synced_at',
            'online',
            // Recording (filled by RecordingService / recording:sync)
            'rec_from',
            'rec_to',
            'rec_days',
            'rec_minutes',
            'rec_gap_count',
            'rec_gap_minutes',
            'rec_gaps',
            'rec_status',
            'rec_error',
            'rec_checked_at',
        ])
        ->get()
        ->map(function ($c) {
            $c->rec_gaps = json_decode($c->rec_gaps ?? '[]', true) ?: [];
            return $c;
        });

    return response()->json([
        'success' => true,
        'data' => $cameras
    ]);
}


    public function AddLiveStream()
    {
        return view('admin.live_stream.live_stream_add');
    } // End Method

    public function StoreLiveStream(Request $request)
    {
        // Validate the input
        $request->validate([
            'ro_name' => 'required|string|max:255',
            'wh_name' => 'required|string|max:255',
            'nvr_dvr.*' => 'required|string|in:DVR,NVR',
            'username.*' => 'required|string|max:255',
            'password.*' => 'required|string|max:255',
            'static_ip.*' => 'required|ip',
            'port.*' => 'required|numeric',
            'channel.*' => 'required|numeric|min:1',
        ]);

        // Check for duplicate Region and Warehouse combination
        $existingEntry = LiveStream::where('ro_name', $request->ro_name)
            ->where('wh_name', $request->wh_name)
            ->first();

        if ($existingEntry) {
            return redirect()->back()->withErrors([
                'error' => 'This Region and Warehouse combination already exists.'
            ])->withInput();
        }

        // Prepare data for bulk insertion
        $dataToInsert = [];
        foreach ($request->nvr_dvr as $index => $nvrDvr) {
            $dataToInsert[] = [
                'ro_name' => trim($request->ro_name),
                'wh_name' => trim($request->wh_name),
                'nvr_dvr' => $nvrDvr,
                'ro_slug' => strtolower(str_replace(' ', '-', preg_replace('/[^A-Za-z0-9 ]/', '', $request->ro_name))),
                'wh_slug' => strtolower(str_replace(' ', '-', preg_replace('/[^A-Za-z0-9 ]/', '', $request->wh_name))),
                'static_ip' => trim($request->static_ip[$index]),
                'port' => trim($request->port[$index]),
                'username' => trim($request->username[$index]),
                'password' => trim($request->password[$index]),
                'channel' => trim($request->channel[$index]),
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ];
        }

        // Insert data into the database
        LiveStream::insert($dataToInsert);

        // Success notification
        $notification = [
            'message' => 'Live Streams Inserted Successfully',
            'alert-type' => 'success'
        ];

        return redirect()->route('all.live_stream')->with($notification);
    }


    public function ViewEditLiveStream($id)
    {
        $live_stream = LiveStream::findOrFail($id); // Get the specific link

        return view('admin.live_stream.live_stream_edit', compact('live_stream'));
    } // End Method

    public function UpdateLiveStream(Request $request, $id)
    {
        
        // Update the NVR/DVR record in the database
        LiveStream::findOrFail($id)->update([
            'ro_name' => trim($request->ro_name),
            'wh_name' => trim($request->wh_name),
            'nvr_dvr' => trim($request->nvr_dvr),
                'ro_slug' => strtolower(str_replace(' ', '-', preg_replace('/[^A-Za-z0-9 ]/', '', $request->ro_name))),
                'wh_slug' => strtolower(str_replace(' ', '-', preg_replace('/[^A-Za-z0-9 ]/', '', $request->wh_name))),
            'static_ip' => trim($request->static_ip),
            'port' => trim($request->port),
            'username' => trim($request->username),
            'password' => trim($request->password),
            'channel' => trim($request->channel),
            'updated_at'   => now(),
        ]);

        $notification = [
            'message'    => 'Livestream Updated Successfully with all Channels',
            'alert-type' => 'success',
        ];

        return redirect()->route('all.live_stream')->with($notification);
    }
    public function DeleteLiveStream($id)
    {
        // Find the NvrDvr record
        $livestream = LiveStream::findOrFail($id);

        // Get the warehouse folder name
        $main_folder =  $livestream->wh_slug;
        $total_channels = $livestream->channel;

        // API endpoint
        $api_url = 'https://cwcstream.cwcnewcctv.in/deletemultichannel.php';

        // Loop through each channel to send the API request
        for ($channel = 1; $channel <= $total_channels; $channel++) {
            $response = $this->deleteStream($api_url, $main_folder, $channel);

            // Check response and handle errors if needed
            if (!$response['success']) {
                return redirect()->back()->withErrors(['message' => 'Error deleting stream for channel ' . $channel]);
            }
        }

        // Send final request to delete the main folder if empty
        $this->deleteMainFolder($api_url, $main_folder);

        // Delete the NvrDvr record from the database
        $livestream->delete();

        $notification = [
            'message' => 'Livestream and associated folders deleted successfully',
            'alert-type' => 'info',
        ];

        return redirect()->back()->with($notification);
    } // End Method

    private function deleteStream($api_url, $main_folder, $channel)
    {
        $response = Http::asForm()->post($api_url, [
            'main_folder' => $main_folder,
            'channel' => $channel,
        ]);

        return $response->json();
    }

    private function deleteMainFolder($api_url, $main_folder)
    {
        $response = Http::asForm()->post($api_url, [
            'main_folder' => $main_folder,
            'delete_main_folder' => 'true', // Ensure this is sent as 'true'
        ]);

        return $response->json();
    }
}
