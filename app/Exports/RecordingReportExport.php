<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Recording report export (filters of the page applied):
 *   1. NVR Summary    — one row per NVR, as on the page
 *   2. Camera Details — one row per camera: from/to, days, recorded time, gaps, status
 *   3. Gaps           — one row per gap: start, end, duration
 */
class RecordingReportExport implements WithMultipleSheets
{
    use Exportable;

    /** Above this many gaps the Gaps sheet only shows a note (memory / time on the server). */
    public const MAX_GAP_ROWS = 20000;

    /** @param Collection $nvrs rows of the filtered report query */
    public function __construct(private Collection $nvrs) {}

    public function sheets(): array
    {
        $ids = $this->nvrs->pluck('id')->all();

        return [
            new RecordingSheet('NVR Summary', [
                'S.No.', 'Region', 'Warehouse', 'Type', 'IP', 'Cameras', 'Checked', 'Recording OK',
                'No Recording', 'Error', 'Oldest Recording', 'Latest Recording', 'Min Days', 'Max Days',
                'Gaps', 'Gap Time', 'Gap Minutes', 'Last Checked',
            ], fn() => $this->summaryRows()),

            new RecordingSheet('Camera Details', [
                'Region', 'Warehouse', 'Type', 'Channel', 'Camera', 'Camera IP', 'Online',
                'Rec. Status', 'Rec. From', 'Rec. To', 'Days', 'Recorded', 'Recorded Minutes',
                'Gaps', 'Gap Time', 'Gap Minutes', 'Checked At', 'Error',
            ], fn() => $this->cameraRows($ids)),

            new RecordingSheet('Gaps', [
                'Region', 'Warehouse', 'Type', 'Channel', 'Camera', 'Gap #', 'Gap Start', 'Gap End',
                'Duration', 'Duration Minutes',
            ], fn() => $this->gapRows($ids)),
        ];
    }

    private function summaryRows(): \Generator
    {
        foreach ($this->nvrs->values() as $i => $n) {
            yield [
                $i + 1, $n->ro_name, $n->wh_name, strtoupper($n->nvr_dvr),
                $n->static_ip . ':' . ($n->http_port ?: $n->port),
                (int) $n->cams, (int) $n->checked, (int) $n->ok, (int) $n->no_rec, (int) $n->err,
                $n->oldest, $n->latest, $n->min_days, $n->max_days,
                (int) $n->gaps, self::duration($n->gap_minutes), (int) $n->gap_minutes,
                $n->last_checked ?: 'Never',
            ];
        }
    }

    private function cameraQuery(array $ids)
    {
        return DB::table('camera_details as c')
            ->join('live_streams as l', 'l.id', '=', 'c.live_stream_id')
            ->whereIn('c.live_stream_id', $ids ?: [0])
            ->orderBy('l.ro_name')->orderBy('l.wh_name')->orderBy('l.id')->orderBy('c.channel_no');
    }

    private function cameraRows(array $ids): \Generator
    {
        $rows = $this->cameraQuery($ids)->select(
            'l.ro_name', 'l.wh_name', 'l.nvr_dvr', 'c.channel_no', 'c.camera_name', 'c.device_ip', 'c.online',
            'c.rec_status', 'c.rec_from', 'c.rec_to', 'c.rec_days', 'c.rec_minutes',
            'c.rec_gap_count', 'c.rec_gap_minutes', 'c.rec_checked_at', 'c.rec_error'
        )->cursor();

        foreach ($rows as $c) {
            yield [
                $c->ro_name, $c->wh_name, strtoupper($c->nvr_dvr), $c->channel_no, $c->camera_name, $c->device_ip,
                (int) $c->online === 1 ? 'Online' : 'Offline',
                match ($c->rec_status) {
                    'ok' => 'OK', 'no_recording' => 'No Recording', 'error' => 'Error', default => 'Not Checked',
                },
                $c->rec_from, $c->rec_to, (int) $c->rec_days,
                self::duration($c->rec_minutes), (int) $c->rec_minutes,
                (int) $c->rec_gap_count, self::duration($c->rec_gap_minutes), (int) $c->rec_gap_minutes,
                $c->rec_checked_at, $c->rec_error,
            ];
        }
    }

    private function gapRows(array $ids): \Generator
    {
        $total = (int) $this->cameraQuery($ids)->sum('c.rec_gap_count');
        if ($total > self::MAX_GAP_ROWS) {
            yield ["Too many gaps to export ({$total}). Filter by Region or Warehouse (max "
                . number_format(self::MAX_GAP_ROWS) . ' gaps) and export again.'];
            return;
        }

        $rows = $this->cameraQuery($ids)->where('c.rec_gap_count', '>', 0)
            ->select('l.ro_name', 'l.wh_name', 'l.nvr_dvr', 'c.channel_no', 'c.camera_name', 'c.rec_gaps')
            ->cursor();

        foreach ($rows as $c) {
            foreach (json_decode($c->rec_gaps ?? '[]', true) ?: [] as $n => $g) {
                yield [
                    $c->ro_name, $c->wh_name, strtoupper($c->nvr_dvr), $c->channel_no, $c->camera_name,
                    $n + 1, $g['start'], $g['end'], self::duration($g['minutes']), $g['minutes'],
                ];
            }
        }
    }

    public static function duration($minutes): string
    {
        $m = (int) round((float) $minutes);
        if ($m <= 0) return '-';
        $d = intdiv($m, 1440); $h = intdiv($m % 1440, 60); $mm = $m % 60;
        return ($d ? "{$d}d " : '') . ($d || $h ? "{$h}h " : '') . "{$mm}m";
    }
}
