<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GenerateMediaMTXConfig extends Command
{
    protected $signature = 'mediamtx:generate';
    protected $description = 'Generate MediaMTX paths without breaking existing config';

    public function handle()
    {
        $baseFile  = '/etc/mediamtx/mediamtx.base.yml';
        $finalFile = '/etc/mediamtx/mediamtx.yml';

        // Load existing config or fallback to base
        if (file_exists($finalFile)) {
            $config = file_get_contents($finalFile);
        } elseif (file_exists($baseFile)) {
            $config = file_get_contents($baseFile);
        } else {
            $this->error("Neither base nor final config found.");
            return Command::FAILURE;
        }

        $pathsYaml = "";
        $pathCount = 0;

        $streams = DB::table('live_streams')->get();

        foreach ($streams as $stream) {

            if (empty($stream->static_ip) || empty($stream->port)) {
                continue;
            }

            $totalChannels = (int) trim($stream->channel);
            if ($totalChannels <= 0) {
                continue;
            }

            $ro = $stream->ro_slug ?: $this->slug($stream->ro_name ?? 'ro');
            $wh = $stream->wh_slug ?: $this->slug($stream->wh_name ?? 'wh');

            $user = rawurlencode($stream->username ?? '');
            $pass = rawurlencode($stream->password ?? '');
            $ip   = trim($stream->static_ip);
            $port = trim($stream->port);

            for ($ch = 1; $ch <= $totalChannels; $ch++) {

                $pathName = "new/{$ro}/{$wh}/{$stream->id}/ch{$ch}";

                if ($stream->nvr_dvr === 'DVR') {
                    $rtsp = "rtsp://{$user}:{$pass}@{$ip}:{$port}/cam/realmonitor?channel={$ch}&subtype=1";
                } else {
                    $rtsp = "rtsp://{$user}:{$pass}@{$ip}:{$port}/Streaming/Channels/{$ch}01";
                }

                $pathsYaml .= "  {$pathName}:\n";
                $pathsYaml .= "    source: {$rtsp}\n";                
                $pathsYaml .= "    rtspTransport: tcp\n";
                $pathsYaml .= "    sourceOnDemand: yes\n\n";

                $pathCount++;
            }
        }

        // ✅ Properly remove existing 'paths:' block (header + all children)
      //  $config = preg_replace('/^paths:\s*\n(?:^[ \t]+.*\n?)*/m', '', $config);

        // Append regenerated paths cleanly
      //  $finalConfig = rtrim($config) . "\n\n###############################################\n# Paths\n###############################################\n\npaths:\n" . $pathsYaml;
        $finalConfig =  rtrim($config) . "\n\n" . $pathsYaml;
        $oldHash = file_exists($finalFile) ? md5_file($finalFile) : '';
        file_put_contents($finalFile, $finalConfig);
        $newHash = md5_file($finalFile);

        if ($oldHash !== $newHash) {
            $this->info("Config changed. Restarting MediaMTX...");

            exec('systemctl restart mediamtx 2>&1', $output, $returnCode);

            if ($returnCode === 0) {
                $this->info("✅ MediaMTX restarted successfully");
            } else {
                $this->error("❌ Failed to restart MediaMTX");
                $this->error(implode("\n", $output));
                return Command::FAILURE;
            }
        } else {
            $this->info("Config unchanged. Restart skipped.");
        }

        $this->info("🎯 Generated {$pathCount} MediaMTX paths.");
        return Command::SUCCESS;
    }

    private function slug(string $value): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/', '-', trim($value)));
    }
}
