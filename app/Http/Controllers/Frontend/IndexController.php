<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\LiveStream;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
 use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class IndexController extends Controller
{
    // ─── Role Guard Helper ──────────────────────────────────────────────────────

    private function checkRoleAccess()
    {
        $user = Auth::user()->load(['region', 'warehouse']);

        // WarehouseManager — can only access links, live, stream
        if ($user->hasRole('WarehouseManager')) {
            $slug = $user->getWhSlug();
            if ($slug) {
                return redirect()->route('cwc.links', ['slug' => $slug]);
            }
            return redirect()->route('login')->with([
                'message'    => 'No warehouse assigned to your account.',
                'alert-type' => 'error',
            ]);
        }

        // RegionalManager — can only access warehouse and below
        if ($user->hasRole('RegionalManager')) {
            $slug = $user->getRoSlug();
            if ($slug) {
                return redirect()->route('cwc.warehouse', ['slug' => $slug]);
            }
            return redirect()->route('login')->with([
                'message'    => 'No region assigned to your account.',
                'alert-type' => 'error',
            ]);
        }

        return null; // allowed to proceed
    }

    // ─── Region List — CorporateOffice, Railtel, SuperAdmin only ───────────────

    public function AllRegion()
    {
        // Block RegionalManager and WarehouseManager
        if ($redirect = $this->checkRoleAccess()) {
            return $redirect;
        }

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
            ->orderBy('live_streams.ro_name', 'asc')
            ->get();

        return view('frontend.index', compact('regions'));
    }

    // ─── Warehouse List — CorporateOffice, Railtel, RegionalManager only ───────

    public function AllWarehouse($slug)
    {
        $user = Auth::user()->load(['region', 'warehouse']);

        // WarehouseManager cannot access warehouse list
        if ($user->hasRole('WarehouseManager')) {
            $whSlug = $user->getWhSlug();
            return $whSlug
                ? redirect()->route('cwc.links', ['slug' => $whSlug])
                : redirect()->route('login');
        }

        // RegionalManager can only see their own region's warehouses
        if ($user->hasRole('RegionalManager')) {
            $allowedSlug = $user->getRoSlug();
            if ($allowedSlug && $allowedSlug !== $slug) {
                return redirect()->route('cwc.warehouse', ['slug' => $allowedSlug]);
            }
        }

        $warehouses = LiveStream::where('ro_slug', $slug)
            ->select('wh_name', 'wh_slug')
            ->distinct()
            ->orderBy('wh_name', 'asc')
            ->get();

        return view('frontend.warehouse', compact('warehouses'));
    }

    // ─── Links — all frontend roles allowed ────────────────────────────────────

   /*  public function AllLinks($slug)
    {
        $user = Auth::user()->load(['region', 'warehouse']);

        // WarehouseManager can only see their own warehouse links
        if ($user->hasRole('WarehouseManager')) {
            $allowedSlug = $user->getWhSlug();
            if ($allowedSlug && $allowedSlug !== $slug) {
                return redirect()->route('cwc.links', ['slug' => $allowedSlug]);
            }
        }

        $links   = LiveStream::where('wh_slug', $slug)->get();
        $wh_name = LiveStream::where('wh_slug', $slug)->first();

        if ($links->isEmpty()) {
            abort(404, 'No records found for the given slug.');
        }

        return view('frontend.workingcctv', compact('links', 'slug', 'wh_name'));
    } */

       

public function AllLinks($slug)
{
    $user = Auth::user()->load(['region', 'warehouse']);

    if ($user->hasRole('WarehouseManager')) {
        $allowedSlug = $user->getWhSlug();
        if ($allowedSlug && $allowedSlug !== $slug) {
            return redirect()->route('cwc.links', ['slug' => $allowedSlug]);
        }
    }

    $links   = LiveStream::where('wh_slug', $slug)->get();
    $wh_name = LiveStream::where('wh_slug', $slug)->first();

    if ($links->isEmpty()) {
        abort(404, 'No records found for the given slug.');
    }

    // fetch channel names per link, key by link id
    

   $channelNames = [];
$deviceStatus = []; // true = connected/fetched ok, false = fetch failed
foreach ($links as $link) {
    $result = $this->getChannelNames($link);
    $channelNames[$link->id] = $result['names'];
    $deviceStatus[$link->id] = $result['connected'];
}

return view('frontend.workingcctv', compact('links', 'slug', 'wh_name', 'channelNames', 'deviceStatus'));
}
/**
 * Fetch channel name map [channel_no => name] for a link, based on nvr_dvr type.
 * Cached 5 min to avoid hammering device on every page load.
 */

private function getChannelNames($link)
{
    $cacheKey = "channel_names_{$link->id}";

    return Cache::remember($cacheKey, 300, function () use ($link) {
        try {
            if (strtolower($link->nvr_dvr) === 'nvr') {
                $names = $this->fetchNvrChannelNames($link);
            } elseif (strtolower($link->nvr_dvr) === 'dvr') {
                $names = $this->fetchDvrChannelNames($link);
            } else {
                $names = [];
            }

            return [
                'names'     => $names,
                'connected' => count($names) > 0, // empty = fetch failed / unreachable
            ];
        } catch (\Exception $e) {
            Log::error("Channel name fetch failed for link {$link->id}: " . $e->getMessage());
            return ['names' => [], 'connected' => false];
        }
    });
}


private function fetchNvrChannelNames($link)
{
    $baseUrl = "http://{$link->static_ip}:{$link->http_port}";

    $namesResp = Http::withDigestAuth($link->username, $link->password)
        ->timeout(5)
        ->get("{$baseUrl}/ISAPI/ContentMgmt/InputProxy/channels");

    if (!$namesResp->successful()) {
        return [];
    }

    $xml = simplexml_load_string($namesResp->body());
    if (!$xml) {
        return [];
    }

    // fetch online/offline status per channel
    $onlineStatus = [];
    $statusResp = Http::withDigestAuth($link->username, $link->password)
        ->timeout(5)
        ->get("{$baseUrl}/ISAPI/ContentMgmt/InputProxy/channels/status");

    if ($statusResp->successful()) {
        $statusXml = simplexml_load_string($statusResp->body());
        if ($statusXml) {
            foreach ($statusXml->InputProxyChannelStatus as $st) {
                $sid = (int) $st->id;
                $online = strtolower((string) $st->online) === 'true';
                $onlineStatus[$sid] = $online;
            }
        }
    }

    $names = [];
    foreach ($xml->InputProxyChannel as $ch) {
        $id   = (int) $ch->id;
        $name = trim((string) $ch->name);

        if (!$id || $name === '') {
            continue;
        }

        // skip if channel confirmed offline
        if (isset($onlineStatus[$id]) && $onlineStatus[$id] === false) {
            continue;
        }

        $names[$id] = $name;
    }
    return $names;
}
/* private function fetchDvrChannelNames($link)
{
    $baseUrl = "http://{$link->static_ip}:{$link->http_port}";

    $namesResp = Http::withDigestAuth($link->username, $link->password)
        ->timeout(5)
        ->get("{$baseUrl}/cgi-bin/configManager.cgi?action=getConfig&name=ChannelTitle");

    if (!$namesResp->successful()) {
        return [];
    }

    $names = [];
    foreach (explode("\n", $namesResp->body()) as $line) {
        if (preg_match('/ChannelTitle\[(\d+)\]=(.+)/', trim($line), $m)) {
            $index = (int) $m[1];
            $name  = trim($m[2]);
            if ($name !== '') {
                $names[$index + 1] = $name;
            }
        }
    }

    if (empty($names)) {
        return [];
    }

    // ── per-channel online check via snapshot.cgi size ──
    foreach ($names as $chId => $name) {
        if (!$this->checkDvrChannelOnline($link, $chId)) {
            unset($names[$chId]);
        }
    }

    return $names;
}

private function checkDvrChannelOnline($link, $channel)
   {
       try {
           $url = "http://{$link->static_ip}:{$link->http_port}/cgi-bin/snapshot.cgi?channel={$channel}";
           $response = Http::withDigestAuth($link->username, $link->password)
               ->timeout(8)
               ->get($url);

           $size = $response->successful() ? strlen($response->body()) : -1;
           Log::info("Channel {$channel} snapshot size: {$size}");

           if (!$response->successful()) {
               return false;
           }

           return strlen($response->body()) > 5000;
       } catch (\Exception $e) {
           Log::error("Channel {$channel} snapshot check failed: " . $e->getMessage());
           return false;
       }
   } */
 private function fetchDvrChannelNames($link)
{
    $url = "http://{$link->static_ip}:{$link->http_port}/cgi-bin/configManager.cgi?action=getConfig&name=ChannelTitle";

    $response = Http::withDigestAuth($link->username, $link->password)
        ->timeout(5)
        ->get($url);

    if (!$response->successful()) {
        return [];
    }

    // response format: table.ChannelTitle[0].Name=Cam1\r\ntable.ChannelTitle[1].Name=Cam2...
    $names = [];
    foreach (explode("\n", $response->body()) as $line) {
        if (preg_match('/ChannelTitle\[(\d+)\]\.Name=(.+)/', trim($line), $m)) {
            $index = (int) $m[1];       // 0-based
            $name  = trim($m[2]);
            $names[$index + 1] = $name; // convert to 1-based channel number
        }
    }
    return $names;
} 

    // ─── Live — all frontend roles allowed ────────────────────────────────────

    public function AllLive($slug)
{
    $user = Auth::user()->load(['region', 'warehouse']);

    if ($user->hasRole('WarehouseManager')) {
        $allowedSlug = $user->getWhSlug();
        if ($allowedSlug && $allowedSlug !== $slug) {
            return redirect()->route('cwc.live', ['slug' => $allowedSlug]);
        }
    }

    $links   = LiveStream::where('wh_slug', $slug)->get();
    $wh_name = LiveStream::where('wh_slug', $slug)->first();

    if ($links->isEmpty()) {
        abort(404, 'No records found for the given slug.');
    }

    $channelNames = [];
    $deviceStatus = [];
    foreach ($links as $link) {
        $result = $this->getChannelNames($link);
        $channelNames[$link->id] = $result['names'];
        $deviceStatus[$link->id] = $result['connected'];
    }

    return view('frontend.livecctv', compact('links', 'slug', 'wh_name', 'channelNames', 'deviceStatus'));
}

    // ─── Stream ────────────────────────────────────────────────────────────────

    public function show($id, $channel)
    {
        $stream = LiveStream::findOrFail($id);

        if ($channel < 1 || $channel > intval($stream->channel)) {
            abort(404, 'Invalid channel number');
        }

        return view('frontend.stream', compact('stream', 'channel'));
    }
}