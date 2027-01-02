<?php

namespace App\Http\Controllers;

use App\Imports\LiveStreamImport;
use App\Models\LiveStream;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
        $livestream = LiveStream::findOrFail($id);

        // Camera details and snapshots of this NVR are removed by the foreign keys (cascade)
        $livestream->delete();

        // The stream folders live on another server. It being down must not block the delete.
        if ($this->deleteStreamFolders($livestream->wh_slug, (int) $livestream->channel)) {
            $notification = [
                'message' => 'Livestream and associated folders deleted successfully',
                'alert-type' => 'info',
            ];
        } else {
            $notification = [
                'message' => 'Livestream deleted, but its folders on the stream server could not be removed',
                'alert-type' => 'warning',
            ];
        }

        return redirect()->back()->with($notification);
    } // End Method

    /** Returns false if any folder could not be removed (details in the log). */
    private function deleteStreamFolders(?string $main_folder, int $total_channels): bool
    {
        if (blank($main_folder)) {
            return true;
        }

        $api_url = 'https://cwcstream.cwcnewcctv.in/deletemultichannel.php';
        $failed  = [];

        try {
            for ($channel = 1; $channel <= $total_channels; $channel++) {
                $response = $this->postToStreamServer($api_url, [
                    'main_folder' => $main_folder,
                    'channel' => $channel,
                ]);

                if (!$response->json('success')) {
                    $failed[] = $channel;
                }
            }

            // Final request to delete the main folder if empty
            $this->postToStreamServer($api_url, [
                'main_folder' => $main_folder,
                'delete_main_folder' => 'true', // Ensure this is sent as 'true'
            ]);
        } catch (ConnectionException $e) {
            // Server unreachable: stop here instead of waiting for every channel
            Log::warning("Stream folder cleanup failed [{$main_folder}]: {$e->getMessage()}");
            return false;
        }

        if ($failed) {
            Log::warning("Stream folder cleanup failed [{$main_folder}] channels: " . implode(',', $failed));
        }

        return !$failed;
    }

    private function postToStreamServer(string $api_url, array $data)
    {
        return Http::asForm()->connectTimeout(3)->timeout(10)->post($api_url, $data);
    }
}
