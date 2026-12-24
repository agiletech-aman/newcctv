<?php

namespace App\Services;

use App\Models\LiveStream;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Reads recording segments for every camera on an NVR, computes
 * from/to dates and gaps, and stores them in camera_details (rec_* columns).
 *
 *   NVR  -> Hikvision ISAPI  (port of hik_recording_days.py)
 *   DVR  -> CP Plus / Dahua CGI (port of nvr_recording_days 1.py)
 */
class RecordingService
{
    /** A break longer than this (seconds) between two segments counts as a gap. */
    public const GAP_THRESHOLD_SECONDS = 60;

    /** Most recent gaps kept in the JSON column; gap totals are computed from this list. */
    private const MAX_STORED_GAPS = 2000;

    /** Safety cap on segments read per camera in one run. */
    private const MAX_SEGMENTS = 100000;

    /** Incremental runs re-read this much before the last known recording end. */
    private const OVERLAP_MINUTES = 10;

    /**
     * Sync recording info for every camera of one NVR into camera_details.
     *
     * First run for a camera (or $full): reads the complete history, oldest recording -> now.
     * Later runs: reads only new recording since the stored rec_to, appends new gaps and
     * drops gaps older than the oldest recording still on the NVR.
     *
     * @return int number of cameras saved
     */
    public function syncNvr(LiveStream $nvr, bool $full = false, ?callable $onCamera = null): int
    {
        $type = strtolower(trim($nvr->nvr_dvr ?? ''));

        try {
            $cameras = match ($type) {
                'nvr'   => $this->hikCameras($nvr),
                'dvr'   => $this->dahuaCameras($nvr),
                default => throw new \RuntimeException("Unknown NVR type '{$nvr->nvr_dvr}'"),
            };
        } catch (\Throwable $e) {
            Log::error("Recording sync [{$nvr->wh_name}] camera list failed: " . $e->getMessage());

            // NVR not reachable: mark its cameras so the report shows it. Earlier
            // from/to/gap data is kept and the next run continues from it.
            DB::table('camera_details')->where('live_stream_id', $nvr->id)->update([
                'rec_status'     => 'error',
                'rec_error'      => Str::limit('NVR not reachable: ' . $e->getMessage(), 250),
                'rec_checked_at' => now(),
                'updated_at'     => now(),
            ]);
            throw $e;
        }

        $existing = DB::table('camera_details')
            ->where('live_stream_id', $nvr->id)
            ->get(['channel_no', 'rec_from', 'rec_to', 'rec_gaps', 'rec_status', 'rec_checked_at'])
            ->keyBy('channel_no');

        $rows  = 0;
        $total = count($cameras);
        if ($onCamera) $onCamera(0, $total);
        foreach ($cameras as $cam) {
            $old = $existing[$cam['channel']] ?? null;
            $now = now();

            try {
                // Continue from earlier data (also after a temporary error), else read full history
                $data = (!$full && $old && in_array($old->rec_status, ['ok', 'error'], true) && $old->rec_to && $old->rec_from)
                    ? $this->incremental($nvr, $type, $cam['channel'], $old, $now)
                    : $this->fullScan($nvr, $type, $cam['channel'], $now);
            } catch (\Throwable $e) {
                Log::warning("Recording sync [{$nvr->wh_name}] ch{$cam['channel']}: " . $e->getMessage());
                $data = ['rec_status' => 'error', 'rec_error' => Str::limit($e->getMessage(), 250)];
            }

            $this->save($nvr, $cam, $data + ['rec_checked_at' => $now]);
            $rows++;
            // Callback returns false to stop (Stop button on the report page)
            if ($onCamera && $onCamera($rows, $total) === false) break;
        }

        return $rows;
    }

    private function segments(LiveStream $nvr, string $type, int $channel, Carbon $from, Carbon $to, int $limit = self::MAX_SEGMENTS): array
    {
        return $type === 'nvr'
            ? $this->hikSegments($nvr, $channel, $from, $to, $limit)
            : $this->dahuaSegments($nvr, $channel, $from, $to, $limit);
    }

    /** Complete history: every segment from the oldest recording up to now. */
    private function fullScan(LiveStream $nvr, string $type, int $channel, Carbon $now): array
    {
        $from     = Carbon::create(2000, 1, 1);
        $segments = $this->segments($nvr, $type, $channel, $from, $now);

        if (!$segments) {
            return $this->noRecording($now);
        }

        [$start, $end, $gaps] = $this->mergeSegments($segments);

        return $this->result($start, $end, $gaps, count($segments), $from, $now);
    }

    /** Only new recording since the stored rec_to; old gaps are kept. */
    private function incremental(LiveStream $nvr, string $type, int $channel, object $old, Carbon $now): array
    {
        $oldFrom = Carbon::parse($old->rec_from);
        $oldTo   = Carbon::parse($old->rec_to);

        // Oldest recording still on the NVR. It only moves forward when the disk
        // overwrites (about once a day), so it is looked up once a day: on the first
        // run of the day. Other runs keep the stored rec_from.
        $oldest = $oldFrom;
        $lastCheck = $old->rec_checked_at ? Carbon::parse($old->rec_checked_at) : null;
        if (!$lastCheck || !$lastCheck->isSameDay($now)) {
            $first = $this->segments($nvr, $type, $channel, Carbon::create(2000, 1, 1), $now, 1);
            if (!$first) {
                return $this->noRecording($now);
            }
            $oldest = $first[0][0];
        }

        // New window, starting a little before the last known end
        $winFrom  = $oldTo->copy()->subMinutes(self::OVERLAP_MINUTES);
        $segments = $this->segments($nvr, $type, $channel, $winFrom, $now);

        // Known recording up to $oldTo, so a gap right after it is detected
        $segments[] = [$winFrom->copy(), $oldTo->copy()];
        [, $end, $newGaps] = $this->mergeSegments($segments);

        // Old gaps: keep those before the window and after the oldest recording
        $gaps = [];
        foreach (json_decode($old->rec_gaps ?? '[]', true) ?: [] as $g) {
            $gs = Carbon::parse($g['start']);
            $ge = Carbon::parse($g['end']);
            if ($ge->lte($oldest) || $gs->gte($winFrom)) continue;
            $gaps[] = [$gs->lt($oldest) ? $oldest->copy() : $gs, $ge];
        }
        foreach ($newGaps as $g) $gaps[] = $g;

        return $this->result($oldest, $end->gt($oldTo) ? $end : $oldTo, $gaps, count($segments) - 1, $winFrom, $now);
    }

    /**
     * Sort + merge segments; a break > GAP_THRESHOLD_SECONDS is a gap.
     *
     * @param  array<int, array{0: Carbon, 1: Carbon}> $segments
     * @return array{0: Carbon, 1: Carbon, 2: array<int, array{0: Carbon, 1: Carbon}>}
     */
    private function mergeSegments(array $segments): array
    {
        usort($segments, fn($a, $b) => $a[0] <=> $b[0]);

        $gaps  = [];
        $start = $segments[0][0];
        $curE  = $segments[0][1];

        foreach (array_slice($segments, 1) as [$s, $e]) {
            if ($curE->diffInSeconds($s, false) > self::GAP_THRESHOLD_SECONDS) {
                $gaps[] = [$curE->copy(), $s->copy()];
            }
            if ($e->gt($curE)) $curE = $e;
        }

        return [$start, $curE, $gaps];
    }

    private function result(Carbon $start, Carbon $end, array $gaps, int $segmentCount, Carbon $searchFrom, Carbon $now): array
    {
        $gaps = array_slice($gaps, -self::MAX_STORED_GAPS);

        $gapSec  = 0;
        $gapList = [];
        foreach ($gaps as [$s, $e]) {
            $sec     = $s->diffInSeconds($e);
            $gapSec += $sec;
            $gapList[] = [
                'start'   => $s->format('Y-m-d H:i:s'),
                'end'     => $e->format('Y-m-d H:i:s'),
                'minutes' => round($sec / 60, 1),
            ];
        }

        return [
            'rec_from'        => $start,
            'rec_to'          => $end,
            // Days from the oldest recording to the latest (same as the Python scripts)
            'rec_days'        => $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1,
            'rec_minutes'     => max(0, intdiv($start->diffInSeconds($end) - $gapSec, 60)),
            'rec_segments'    => $segmentCount,
            'rec_gap_count'   => count($gapList),
            'rec_gap_minutes' => intdiv($gapSec, 60),
            'rec_gaps'        => json_encode($gapList),
            'rec_search_from' => $searchFrom->year > 2000 ? $searchFrom : null,
            'rec_search_to'   => $now,
            'rec_status'      => 'ok',
            'rec_error'       => null,
        ];
    }

    private function noRecording(Carbon $now): array
    {
        return [
            'rec_from' => null, 'rec_to' => null,
            'rec_days' => 0, 'rec_minutes' => 0, 'rec_segments' => 0,
            'rec_gap_count' => 0, 'rec_gap_minutes' => 0, 'rec_gaps' => '[]',
            'rec_search_from' => null, 'rec_search_to' => $now,
            'rec_status' => 'no_recording', 'rec_error' => null,
        ];
    }

    /** Update the camera_details row (insert one if the camera is not there yet). */
    private function save(LiveStream $nvr, array $cam, array $data): void
    {
        $data['updated_at'] = now();
        $key = ['live_stream_id' => $nvr->id, 'channel_no' => $cam['channel']];

        if (!DB::table('camera_details')->where($key)->update($data)) {
            if (DB::table('camera_details')->where($key)->exists()) return;
            DB::table('camera_details')->insert($key + $data + [
                'camera_name' => $cam['name'],
                'device_ip'   => $cam['ip'],
                'created_at'  => now(),
            ]);
        }
    }

    // ───────────────────────── Helpers ─────────────────────────

    private function parseTime(string $value): Carbon
    {
        // "2026-12-01T10:00:00Z" / "2026-12-01 10:00:00" -> local naive time (as the scripts do)
        return Carbon::createFromFormat('Y-m-d H:i:s', substr(str_replace('T', ' ', trim($value)), 0, 19));
    }

    // ───────────────────────── Shared HTTP ─────────────────────────

    private function baseUrl(LiveStream $nvr): string
    {
        // http_port empty: RTSP port 10xx maps to web port 80xx on these sites (1080 -> 8080)
        $port = $nvr->http_port
            ?: (preg_match('/^10(\d\d)$/', (string) $nvr->port, $m) ? "80{$m[1]}" : '80');
        return "http://{$nvr->static_ip}:{$port}";
    }

    private function http(LiveStream $nvr)
    {
        return Http::withDigestAuth($nvr->username, $nvr->password)->timeout(60)->connectTimeout(10);
    }

    // ───────────────────────── Hikvision (ISAPI) ─────────────────────────

    private function xml(string $body): \SimpleXMLElement
    {
        $body = preg_replace('/\sxmlns(:\w+)?="[^"]*"/', '', $body);
        $xml  = simplexml_load_string($body);
        if (!$xml) throw new \RuntimeException('Invalid XML from NVR');
        return $xml;
    }

    private function hikCameras(LiveStream $nvr): array
    {
        $res = $this->http($nvr)->get($this->baseUrl($nvr) . '/ISAPI/ContentMgmt/InputProxy/channels');
        $res->throw();

        $cams = [];
        foreach ($this->xml($res->body())->InputProxyChannel as $ch) {
            $ip = trim((string) $ch->sourceInputPortDescriptor->ipAddress);
            if (in_array($ip, ['', '0.0.0.0', '192.168.0.0'], true)) continue; // no camera added
            $id = (int) $ch->id;
            $cams[] = ['channel' => $id, 'name' => trim((string) $ch->name) ?: "Channel {$id}", 'ip' => $ip];
        }
        return $cams;
    }

    private function hikSegments(LiveStream $nvr, int $channel, Carbon $from, Carbon $to, int $limit = self::MAX_SEGMENTS): array
    {
        $segments = [];
        $position = 0;
        $searchId = (string) Str::uuid();
        $track    = $channel * 100 + 1; // main stream
        $page     = min(50, $limit);

        do {
            // "Postion" spelling is Hikvision's
            $body = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<CMSearchDescription>
  <searchID>{$searchId}</searchID>
  <trackIDList><trackID>{$track}</trackID></trackIDList>
  <timeSpanList><timeSpan>
    <startTime>{$from->format('Y-m-d\TH:i:s')}Z</startTime>
    <endTime>{$to->format('Y-m-d\TH:i:s')}Z</endTime>
  </timeSpan></timeSpanList>
  <maxResults>{$page}</maxResults>
  <searchResultPostion>{$position}</searchResultPostion>
  <metadataList><metadataDescriptor>//recordType.meta.std-cgi.com</metadataDescriptor></metadataList>
</CMSearchDescription>
XML;
            $res = $this->http($nvr)->withBody($body, 'application/xml')
                ->post($this->baseUrl($nvr) . '/ISAPI/ContentMgmt/search');
            $res->throw();
            $xml = $this->xml($res->body());

            $items = $xml->matchList->searchMatchItem ?? [];
            $count = 0;
            foreach ($items as $item) {
                $count++;
                $s = (string) $item->timeSpan->startTime;
                $e = (string) $item->timeSpan->endTime;
                if ($s && $e) $segments[] = [$this->parseTime($s), $this->parseTime($e)];
            }
            $position += $count;
            $more = strtoupper((string) $xml->responseStatusStrg) === 'MORE';
        } while ($more && $count > 0 && count($segments) < $limit);

        return $segments;
    }

    // ───────────────────────── CP Plus / Dahua (CGI) ─────────────────────────

    private function cgi(LiveStream $nvr, string $path): string
    {
        $res = $this->http($nvr)->get($this->baseUrl($nvr) . '/cgi-bin/' . $path);
        $res->throw();
        return $res->body();
    }

    private function dahuaCameras(LiveStream $nvr): array
    {
        $titles = $this->cgi($nvr, 'configManager.cgi?action=getConfig&name=ChannelTitle');
        preg_match_all('/ChannelTitle\[(\d+)\]\.Name=([^\r\n]*)/', $titles, $m, PREG_SET_ORDER);

        $ips = [];
        try {
            $remote = $this->cgi($nvr, 'configManager.cgi?action=getConfig&name=RemoteDevice');
            preg_match_all('/NETCAMERA_INFO_(\d+)\.Address=([^\r\n]*)/', $remote, $rm, PREG_SET_ORDER);
            foreach ($rm as [, $i, $ip]) $ips[(int) $i] = trim($ip);
        } catch (\Throwable) {
            // analog DVRs have no RemoteDevice config
        }

        $cams = [];
        foreach ($m as [, $index, $name]) {
            $ip = $ips[(int) $index] ?? null;
            if ($ips && in_array($ip, [null, '', '192.168.0.0'], true)) continue; // no camera added
            $ch = (int) $index + 1;
            $cams[] = ['channel' => $ch, 'name' => trim($name) ?: "Channel {$ch}", 'ip' => $ip];
        }

        // Fall back to the channel count in DB
        if (!$cams) {
            for ($ch = 1; $ch <= (int) $nvr->channel; $ch++) {
                $cams[] = ['channel' => $ch, 'name' => "Channel {$ch}", 'ip' => null];
            }
        }
        return $cams;
    }

    private function dahuaSegments(LiveStream $nvr, int $channel, Carbon $from, Carbon $to, int $limit = self::MAX_SEGMENTS): array
    {
        preg_match('/result=(\d+)/', $this->cgi($nvr, 'mediaFileFind.cgi?action=factory.create'), $om);
        if (!$om) throw new \RuntimeException('mediaFileFind factory.create failed');
        $obj = $om[1];

        $segments = [];
        $page     = min(100, $limit);
        try {
            $start = $from->format('Y-m-d') . '%20' . $from->format('H:i:s');
            $end   = $to->format('Y-m-d') . '%20' . $to->format('H:i:s');
            try {
                $this->cgi($nvr, "mediaFileFind.cgi?action=findFile&object={$obj}"
                    . "&condition.Channel={$channel}&condition.StartTime={$start}&condition.EndTime={$end}");
            } catch (\Illuminate\Http\Client\RequestException $e) {
                if ($e->response->status() === 400) return []; // some firmware: no files found
                throw $e;
            }

            do {
                $text = $this->cgi($nvr, "mediaFileFind.cgi?action=findNextFile&object={$obj}&count={$page}");
                preg_match('/found=(\d+)/', $text, $fm);
                $found = (int) ($fm[1] ?? 0);

                preg_match_all('/items\[(\d+)\]\.(StartTime|EndTime)=([\d-]+ [\d:]+)/', $text, $im, PREG_SET_ORDER);
                $byIndex = [];
                foreach ($im as [, $i, $key, $val]) $byIndex[(int) $i][$key] = $val;
                foreach ($byIndex as $it) {
                    if (isset($it['StartTime'], $it['EndTime'])) {
                        $segments[] = [$this->parseTime($it['StartTime']), $this->parseTime($it['EndTime'])];
                    }
                }
            } while ($found >= $page && count($segments) < $limit);
        } finally {
            foreach (['close', 'destroy'] as $action) {
                try { $this->cgi($nvr, "mediaFileFind.cgi?action={$action}&object={$obj}"); } catch (\Throwable) {}
            }
        }

        return $segments;
    }
}
