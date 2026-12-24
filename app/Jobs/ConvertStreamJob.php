<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ConvertStreamJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $link;
    public $main_folder;

    public function __construct($link, $main_folder)
    {
        $this->link = $link;
        $this->main_folder = $main_folder;
    }

    public function handle()
    {
         \Log::info("ConvertStreamJob STARTED for link ID {$this->link->id}");
        $baseDir = "/var/www/newcctv/public/livefeed";

        for ($channel = 1; $channel <= $this->link->channel; $channel++) {

            $rtsp = $this->generateRTSPUrl($channel);
            $outputDir = "{$baseDir}/{$this->main_folder}/{$this->link->id}/channel_{$channel}";

            // 1️⃣ Create directory
            if (!is_dir($outputDir)) {
                mkdir($outputDir, 0755, true);
            }

            // 2️⃣ Kill existing FFmpeg for same RTSP
            exec("ps aux | grep ffmpeg | grep " . escapeshellarg($rtsp) . " | grep -v grep | awk '{print $2}' | xargs -r kill -9");

            // 3️⃣ Cleanup script
            $cleanupScript = "{$outputDir}/cleanup.sh";
            file_put_contents($cleanupScript, $this->cleanupScript($outputDir));
            chmod($cleanupScript, 0755);

            // 4️⃣ Start cleanup script
            exec("nohup bash {$cleanupScript} >> {$outputDir}/cleanup.log 2>&1 &");

            // 5️⃣ FFmpeg command
            $ffmpegCmd = "nohup nice -n 19 ionice -c2 -n7 ffmpeg "
                . "-rtsp_transport tcp -i '{$rtsp}' "
                . "-probesize 50M -analyzeduration 5000000 "
                . "-rtbufsize 15M "
                . "-c:v libx264 -preset ultrafast -tune zerolatency "
                . "-crf 24 -maxrate 2500k -bufsize 5000k "
                . "-r 15 -g 30 -sc_threshold 0 "
                . "-c:a aac -b:a 128k -ac 1 "
                . "-s 1280x720 "
                . "-f hls "
                . "-hls_time 2 "
                . "-hls_list_size 6 "
                . "-hls_flags delete_segments+independent_segments "
                . "-hls_segment_filename '{$outputDir}/segment_%03d.ts' "
                . "'{$outputDir}/output.m3u8' "
                . "> '{$outputDir}/ffmpeg.log' 2>&1 &";

            exec($ffmpegCmd);
        }
         \Log::info("FFmpeg command executed for link ID {$this->link->id}");
    }

    private function generateRTSPUrl($channel)
    {
         $user = rawurlencode($this->link->username);
    $pass = rawurlencode($this->link->password);
        if ($this->link->nvr_dvr === "DVR") {
            return "rtsp://{$user}:{$pass}@{$this->link->static_ip}:{$this->link->port}/cam/realmonitor?channel={$channel}&subtype=0";
        }

        return "rtsp://{$user}:{$pass}@{$this->link->static_ip}:{$this->link->port}/Streaming/Channels/{$channel}01";
    }

    private function cleanupScript($dir)
    {
        return <<<BASH
#!/bin/bash

DIR="$dir"
LOG="\$DIR/cleanup.log"
PLAYLIST="\$DIR/output.m3u8"
RETENTION_MIN=2

echo "Cleanup started at \$(date)" >> \$LOG

while true; do
    if [ -f "\$PLAYLIST" ]; then
        active=\$(grep -o 'segment_[0-9]*.ts' "\$PLAYLIST")
        for f in \$DIR/segment_*.ts; do
            name=\$(basename \$f)
            if ! echo "\$active" | grep -q "\$name"; then
                find "\$f" -mmin +\$RETENTION_MIN -delete
            fi
        done
    fi
    sleep 60
done
BASH;
    }
}
