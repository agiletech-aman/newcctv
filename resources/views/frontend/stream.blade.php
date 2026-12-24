<html lang="en">
<head>
    <meta charset="UTF-8" />

    <title>CWC CCTV LIve Stream</title>

    <script src="https://cdn.jsdelivr.net/npm/swarmcloud-jwplayer-hlsjs@0.1.1/dist/jwplayer.hlsjs.min.js"></script>
    <script src="//ssl.p.jwpcdn.com/player/v/8.30.0/jwplayer.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/@swarmcloud/hls@latest/hls.min.js"></script>
   
</head>
<body>
<div id="wrapper">
    <div id="player"></div>
</div>

<script>
    jwplayer.key = "uoW6qHjBL3KNudxKVnwa3rt5LlTakbko9e6aQ6VUyKQ=";
    var p2pConfig = {
        live: false,        // set to true in live mode
        swFile: './sw.js',
        // trackerZone: 'hk',        // if using Hongkong tracker
        // trackerZone: 'us',        // if using USA tracker
        // token: YOUR_TOKEN
        // Other p2pConfig options provided by CDNBye
    }
    const isSamsungBrowser = navigator.userAgent.indexOf('SamsungBrowser') > - 1;
    if (!isSamsungBrowser && !Hls.P2pEngine.isMSESupported() || Hls.P2pEngine.getBrowser() === 'Mac-Safari') {
        // use ServiceWorker based p2p engine, need additional file sw.js
        new Hls.P2pEngine.ServiceWorkerEngine(p2pConfig)
    }
    var player = jwplayer("player");
    Hls.P2pEngine.tryRegisterServiceWorker(p2pConfig).then(() => {
        player.setup({
           // file: "https://new.cwcnewcctv.in/livefeed/{{ $stream->wh_slug }}/{{ $stream->id }}/channel_{{ $channel }}/output.m3u8?v=" + new Date().getTime(),
           file: "https://webrtc.cwcnewcctv.in/new/{{ $stream->ro_slug }}/{{ $stream->wh_slug }}/{{ $stream->id }}/ch{{ $channel }}/index.m3u8?v=" + new Date().getTime(),
           width: "100%",
                height: "100%",
                aspectratio: "16:9",
            autostart: true,
            hlsjsdefault: true,
            hlsjsConfig: {
                liveSyncDurationCount: 10,
                // debug: true,
                // Other hlsjsConfig options provided by hls.js
                p2pConfig
            },
        });
    })
    jwplayer_hls_provider.attach();
</script>
</body>
</html>
