<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Jobs\ConvertStreamJob;
use App\Jobs\ProcessStreamJob;
use App\Models\LiveStream;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Log;

class IndexController extends Controller
{
     private $rtmp_server = "rtmp://216.48.180.123";
    private $hls_server = "https://rtmp.cwcnewcctv.in";
    public function AllRegion()
    {
        $regions = LiveStream::select('live_streams.*')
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
            ->get();

        return view('frontend.index', compact('regions'));
    } //end method

    public function AllWarehouse($slug)
    {
        $warehouses = LiveStream::where('ro_slug', $slug)->select('wh_name', 'wh_slug') // Select only necessary columns
        ->distinct() // Ensure only distinct `wh_name` values are retrieved
        ->orderBy('wh_name', 'asc') // Order alphabetically by `wh_name`
        ->get();
        return view('frontend.warehouse', compact('warehouses'));
    } //end method

    public function AllLinks($slug)
{
    // Retrieve all entries matching the warehouse slug
    $links = LiveStream::where('wh_slug', $slug)->get();
    $wh_name = LiveStream::where('wh_slug', $slug)->first();
    if ($links->isEmpty()) {
        abort(404, 'No records found for the given slug.');
    }

    // Dispatch the job without waiting for completion
    foreach ($links as $link) {
        $main_folder = strtolower(str_replace(' ', '_', $link->wh_slug));

        // Dispatch job to process stream conversion for each link
        ConvertStreamJob::dispatch($link, $main_folder);
    }

    // Immediately redirect to the loading page
    return view('frontend.links', compact('links', 'slug','wh_name'));;
}


/*public function AllLive($slug)
{
    $links = LiveStream::where('wh_slug', $slug)->get();
    $wh_name = LiveStream::where('wh_slug', $slug)->first();
    
    if ($links->isEmpty()) {
        abort(404, 'No records found for the given slug.');
    }

    // Queue streaming jobs instead of processing synchronously
    foreach ($links as $link) {
        for ($channel = 1; $channel <= $link->channel; $channel++) {
            dispatch(new ProcessStreamJob($link, $channel));
        }
    }

    // Return view immediately without waiting for streams
    return view('frontend.live', compact('links', 'slug', 'wh_name'));
}

public function retryStream(Request $request, $linkId, $channel)
{
    try {
        $stream = LiveStream::findOrFail($linkId);
        
        // Dispatch the process stream job
        ProcessStreamJob::dispatch($stream, $channel)
            ->delay(now()->addSeconds(2)); // Add small delay to allow cleanup
            
        return response()->json(['success' => true]);
    } catch (Exception $e) {
        Log::error("Error retrying stream: " . $e->getMessage());
        return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
    }
}*/
 public function AllLive($slug)
{
    try {
        Log::info("Starting AllLive for slug: {$slug}");
        
        $links = LiveStream::where('wh_slug', $slug)->get();
        $wh_name = LiveStream::where('wh_slug', $slug)->first();
        
        if ($links->isEmpty()) {
            Log::warning("No records found for slug: {$slug}");
            abort(404, 'No records found for the given slug.');
        }

        Log::info("Found {$links->count()} streams for slug: {$slug}");
        
        // Queue streaming jobs with duplicate prevention
        foreach ($links as $link) {
            for ($channel = 1; $channel <= $link->channel; $channel++) {
                try {
                    $unique_id = Str::slug("{$link->wh_slug}_{$link->id}_ch{$channel}");
                    $cache_key = "stream_job_{$unique_id}";
                    
                    Log::info("Processing stream: {$unique_id}", [
                        'warehouse' => $link->wh_name,
                        'channel' => $channel
                    ]);
                    
                    // Check if job is already running
                    if (!Cache::has($cache_key)) {
                        // Set cache with 5-minute expiration
                        Cache::put($cache_key, true, 300);
                        
                        // Calculate delay based on channel number
                        $delay = $channel * 2;
                        
                        Log::info("Dispatching stream job", [
                            'stream_id' => $unique_id,
                            'delay' => $delay,
                            'cache_key' => $cache_key
                        ]);
                        
                        // Dispatch job with delay
                        ProcessStreamJob::dispatch($link, $channel)
                            ->delay(now()->addSeconds($delay))
                            ->onQueue('default');
                            
                    } else {
                        Log::info("Stream job already running", [
                            'stream_id' => $unique_id
                        ]);
                    }
                } catch (\Exception $e) {
                    Log::error("Error processing channel {$channel} for warehouse {$link->wh_name}", [
                        'error' => $e->getMessage(),
                        'stream_id' => $unique_id ?? null
                    ]);
                    // Continue with next channel even if one fails
                    continue;
                }
            }
        }
        
        Log::info("Completed AllLive processing for slug: {$slug}");
        return view('frontend.live', compact('links', 'slug', 'wh_name'));
        
    } catch (\Exception $e) {
        Log::error("Critical error in AllLive", [
            'slug' => $slug,
            'error' => $e->getMessage()
        ]);
        abort(500, 'An error occurred while processing the streams.');
    }
}

public function retryStream(Request $request, $linkId, $channel)
{
    try {
        Log::info("Attempting to retry stream", [
            'link_id' => $linkId,
            'channel' => $channel
        ]);
        
        $stream = LiveStream::findOrFail($linkId);
        $unique_id = Str::slug("{$stream->wh_slug}_{$stream->id}_ch{$channel}");
        $cache_key = "stream_job_{$unique_id}";
        
        // Check if job is already running
        if (!Cache::has($cache_key)) {
            Log::info("Starting retry for stream", [
                'stream_id' => $unique_id,
                'warehouse' => $stream->wh_name
            ]);
            
            Cache::put($cache_key, true, 300);
            
            // Dispatch job immediately for retry
            ProcessStreamJob::dispatch($stream, $channel)
                ->onQueue('default');
                
            Log::info("Retry job dispatched successfully", [
                'stream_id' => $unique_id
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Stream retry initiated'
            ]);
        } else {
            Log::info("Retry skipped - stream job already running", [
                'stream_id' => $unique_id
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Stream process already running'
            ]);
        }
        
    } catch (\Exception $e) {
        Log::error("Error retrying stream", [
            'link_id' => $linkId,
            'channel' => $channel,
            'error' => $e->getMessage()
        ]);
        
        return response()->json([
            'success' => false,
            'error' => 'Failed to retry stream: ' . $e->getMessage()
        ], 500);
    }
}

   
    

}
