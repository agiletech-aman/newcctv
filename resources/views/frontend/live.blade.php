<!DOCTYPE html>
<html lang="en" class="no-js">

<head>
    <meta charset="utf-8" />
    <title>CWC CCTV LIVE VIEW</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <meta name="theme-color" content="#e8f1ff" />
    <link rel="shortcut icon" href="{{ asset('backend/assets/images/favicon.ico') }}">

    <link href="{{ asset('frontend/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('frontend/css/style.css') }}" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" rel="stylesheet">

    <script src="{{ asset('backend/assets/libs/jquery/jquery.min.js') }}"></script>
    <script src="{{ asset('backend/assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/swarmcloud-jwplayer-hlsjs@0.1.1/dist/jwplayer.hlsjs.min.js"></script>
    <script src="//ssl.p.jwpcdn.com/player/v/8.30.0/jwplayer.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/swarmcloud-hls@latest/dist/hls.min.js"></script>


    <style>
        section.hero-spacing {
            background: #f5f5f5;
            padding: 62px;
        }

        a.btn.back-home {
            background: #fff;
        }

        .video-container {
            position: relative;
            text-align: center;
        }

        video::-webkit-media-controls-time-remaining-display,
        video::-webkit-media-controls-current-time-display,
        video::-webkit-media-controls-timeline,
        video::-webkit-media-controls-seek-bar,
        video::-moz-progress-bar,
        video::-media-controls-panel {
            display: none !important;
        }

        .stream-error {
            padding: 15px;
            text-align: center;
        }

        .loading-text {
            margin-top: 10px;
            text-align: center;
            color: #666;
        }

        .alert {
            margin-bottom: 0;
        }

        .btn-primary {
            margin-left: 10px;
        }
    </style>
</head>

<body>
    <!-- Header -->
    <header style="background: #f5f5f5">
        <div class="p-4">
            <center><img src="{{ asset('frontend/images/logo-cwc.png')}}" class="img-fluid" /></center>
        </div>
    </header>

    <!-- Page Title -->
    <div class="sec-heading text-center pera-block header">
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <div class="about-content-home m-mb60 pera-block text-center">
                    <h3 class="mb-0 p-4">{{ strtoupper($wh_name->wh_name) }}
                        <a href="{{ route('admin.logout') }}" class="btn back-home bg-white">
                            <span><i class="fa fa-home" aria-hidden="true"></i></span> Logout
                        </a>
                    </h3>
                </div>
            </div>
        </div>
    </div>

    <!-- Stream Section -->
    <section class="hero-spacing">
        <div class="container">
            @if(Auth::user()->hasAnyRole(['SuperAdmin', 'CorporateOffice', 'Railtel', 'RegionalManager']))
            <a href="{{ route('cwc.region') }}" class="flaot-right btn back-home">
                <span><i class="fa fa-home" aria-hidden="true"></i></span> Back to Regions
            </a>
            @endif
            @foreach ($links as $key=>$link)
            <section class="mb-5">
                <h3 class="mb-4">NVR {{ $key+1 }}</h3>
                <div class="row">
                    @for ($channel = 1; $channel <= $link->channel; $channel++)
                        @php
                        $unique_id = Str::slug("{$link->wh_slug}_{$link->id}_ch{$channel}");
                        $rtmp_url = "rtmp://164.52.208.210/live/{$unique_id}";
                        $hls_url = "https://rtmp.cwcnewcctv.in/hls/{$unique_id}/index.m3u8";
                        @endphp
                        <div class="col-md-6 col-lg-6 mb-3">
                            <div class="card video-container p-3">
                                <h5 class="mb-3">Camera {{ $channel }}</h5>
                                <div id="player_{{$link->id}}_{{$channel}}" style="display: none;"></div>
                                <img src="{{ asset('frontend/images/loading.gif')}}" alt="Loading..." class="loading-image" id="loading_image_{{$link->id}}_{{$channel}}">
                                <input type="hidden" id="rtmp_url_{{$link->id}}_{{$channel}}" value="{{ $rtmp_url }}">
                                <input type="hidden" id="hls_url_{{$link->id}}_{{$channel}}" value="{{ $hls_url }}">
                            </div>
                        </div>
                        @endfor
                </div>
            </section>
            @endforeach
        </div>
    </section>


    <!-- Footer -->
    <footer>
        <div class="p-4">
            <center>
                <span style="background-color: #fff;">
                    <a href="#"><img width="56" height="auto" alt="RailTel Logo" src="{{ asset('frontend/images/railtel-logo.png')}}" /></a>
                </span>
            </center>
            <center>
                <b><span style="font-size: 9pt">Developed And Maintained By</span>
                    <a href="https://www.railtel.in/"><span style="font-size: 9pt; color: #2212ff;">Railtel</span></a></b>
            </center>
        </div>
    </footer>

    <script>
        jwplayer.key = "uoW6qHjBL3KNudxKVnwa3rt5LlTakbko9e6aQ6VUyKQ=";

        document.addEventListener('DOMContentLoaded', () => {
            @foreach($links as $link)
            @for($channel = 1; $channel <= $link - > channel; $channel++)
            initializePlayer('{{$link->id}}', '{{$channel}}');
            @endfor
            @endforeach
        });

        function initializePlayer(linkId, channel) {
            const playerDiv = document.getElementById(`player_${linkId}_${channel}`);
            const loadingImage = document.getElementById(`loading_image_${linkId}_${channel}`);
            const hlsUrl = document.getElementById(`hls_url_${linkId}_${channel}`).value;

            let checkInterval = setInterval(() => {
                checkHlsUrlAvailability(hlsUrl, (isAvailable) => {
                    if (isAvailable) {
                        clearInterval(checkInterval); // Stop checking once it's available
                        // Hide the loading image and show the player
                        loadingImage.style.display = 'none';
                        playerDiv.style.display = 'block';
                        setupPlayer(playerDiv, hlsUrl);
                    } else {
                        console.log(`Waiting for HLS stream to be available for camera ${channel}...`);
                    }
                });
            }, 5000); // Check every 5 seconds
        }

        function checkHlsUrlAvailability(hlsUrl, callback) {
            const xhr = new XMLHttpRequest();
            xhr.open('HEAD', hlsUrl, true);
            xhr.onload = function() {
                if (xhr.status >= 200 && xhr.status < 300) {
                    callback(true); // HLS stream is available
                } else {
                    callback(false); // HLS stream is not available
                }
            };
            xhr.onerror = function() {
                callback(false); // Error in checking URL
            };
            xhr.send();
        }

        function setupPlayer(playerDiv, hlsUrl) {
            const player = jwplayer(playerDiv);
            player.setup({
                file: hlsUrl,
                type: "hls",
                width: "100%",
                height: 288,
                primary: "html5",
                hlshtml: true,
                autostart: true,
                analytics: {
                    enabled: true,
                    debug: true
                }
            });

            // Error handling
            player.on('error', function(e) {
                console.error(`Player error for camera ${channel}:`, e);
            });

            // Quality monitoring
            player.on('levelsChanged', function(e) {
                console.log(`Quality level changed for camera ${channel}:`, e.currentQuality);
            });
        }
    </script>


</body>

</html>