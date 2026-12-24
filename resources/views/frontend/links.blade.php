<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <title>CWC CCTV LIVE VIEW</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <meta name="theme-color" content="#e8f1ff" />
    <meta name="description" content="CWC CCTV Live View System" />
    <link rel="shortcut icon" href="{{ asset('backend/assets/images/favicon.ico') }}">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" rel="stylesheet">

    <!-- Preload critical resources -->
    <link rel="preload" href="{{ asset('frontend/css/bootstrap.min.css') }}" as="style">
    <link rel="preload" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" as="style">

    <!-- Stylesheets -->
    <link href="{{ asset('frontend/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('frontend/css/style.css') }}" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" rel="stylesheet">

    <style>
        a.btn.back-home {
            background: #fff;
        }
        :root {
            --primary-color: #007bff;
            --primary-hover: #0056b3;
            --background-color: #f5f5f5;
            --card-background: #ffffff;
            --text-color: #333333;
        }

        body {
            color: var(--text-color);
            background-color: var(--background-color);
        }

        .hero-spacing {
            padding: 2rem 1rem;
        }

        .camera-container {
            background: var(--card-background);
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            margin-bottom: 1.5rem;
            transition: transform 0.2s ease;
        }

        .camera-container:hover {
            transform: translateY(-2px);
        }

        .video-container {
            position: relative;
            aspect-ratio: 16/9;
            background: #000;
            border-radius: 4px;
            overflow: hidden;
        }

        .video-container video {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .stream-status {
            position: absolute;
            top: 10px;
            right: 10px;
            padding: 4px 8px;
            border-radius: 4px;
            background: rgba(0, 0, 0, 0.7);
            color: #fff;
            font-size: 0.8rem;
        }

        .error-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            color: #fff;
            display: none;
            justify-content: center;
            align-items: center;
            text-align: center;
            padding: 1rem;
        }

        .btn-back {
            background: var(--card-background);
            border: 1px solid #ddd;
            padding: 0.5rem 1rem;
            border-radius: 4px;
            transition: all 0.2s ease;
        }

        .btn-back:hover {
            background: var(--background-color);
            transform: translateY(-1px);
        }

        footer {
            margin-top: 2rem;
            padding: 1rem;
            background: var(--card-background);
            border-top: 1px solid #ddd;
        }

        @media (max-width: 768px) {
            .hero-spacing {
                padding: 1rem 0.5rem;
            }
        }

        video::-webkit-media-controls-time-remaining-display,
        video::-webkit-media-controls-current-time-display,
        video::-webkit-media-controls-timeline,
        video::-webkit-media-controls-seek-bar {
            display: none !important;
        }

        video::-moz-progress-bar,
        video::-media-controls-panel {
            display: none !important;
        }
    </style>
</head>

<body>
    <header class="py-3">
        <div class="container text-center">
            <img src="{{ asset('frontend/images/logo-cwc.png')}}" alt="CWC Logo" class="img-fluid" loading="lazy">
        </div>
    </header>

    <div class="sec-heading text-center pera-block header">
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <div class="about-content-home m-mb60 pera-block text-center">
                    <h3 class="mb-0 p-4">{{ strtoupper($wh_name->wh_name) }}
                        <a href="{{ route('admin.logout') }}" class="btn back-home bg-white">
                            <span><i class="fa fa-sign-out" aria-hidden="true"></i></span> Logout
                        </a>
                    </h3>
                </div>
            </div>
        </div>
    </div>


    <main class="hero-spacing">
        <div class="container">
           @if(Auth::user()->hasAnyRole(['SuperAdmin', 'CorporateOffice', 'Railtel', 'RegionalManager']))
            <a href="{{ route('cwc.region') }}" class="flaot-right btn back-home">
                <span><i class="fa fa-arrow-left" aria-hidden="true"></i></span> Back to Regions
            </a>
            @endif
            @foreach ($links as $key=>$link)
            <section class="mb-5">
                <h3 class="mb-4">NVR {{ $key+1 }}
                     
                </h3>
                <div class="row">
                    @for ($channel = 1; $channel <= $link->channel; $channel++)
                        @php
                        $unique_id = "{$link->id}/channel_{$channel}";
                        $stream_url = "https://cwcstream.cwcnewcctv.in/streams/{$link->wh_slug}/{$unique_id}/output.m3u8";
                        @endphp
                        <div class="col-md-6 col-lg-6 ">
                            <div class="camera-container p-3">
                                <h5 class="mb-3">Camera {{ $channel }}</h5>
                                <div class="video-container" id="container_{{ $link->id }}_{{ $channel }}">
                                    <video
                                        id="video_{{ $link->id }}_{{ $channel }}"
                                        playsinline controls
                                        muted
                                        autoplay></video>
                                    <div class="stream-status" id="status_{{ $link->id }}_{{ $channel }}">
                                        Connecting...
                                    </div>
                                    <div class="error-overlay" id="error_{{ $link->id }}_{{ $channel }}">
                                        <div>
                                            <p class="mb-2">Stream connection lost</p>
                                            <button class="btn btn-sm btn-light" onclick="retryStream('{{ $link->id }}', {{ $channel }}, '{{ $stream_url }}')">
                                                Retry
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <input type="hidden" id="stream_url_{{ $link->id }}_{{ $channel }}" value="{{ $stream_url }}">
                            </div>
                        </div>
                        @endfor
                </div>
            </section>
            @endforeach
        </div>
    </main>

  
    <!-- Start Footer -->
    <footer style="background-image: initial; background-position: initial; background-size: initial; background-repeat: initial; background-attachment: initial; background-origin: initial; background-clip: initial;">
        <div class="p-4">
            <center>
                <span style="background-color: #fff;">
                    <a href="#"><img width="86" height="50" alt="" style="width: 56px; height: auto" src="{{ asset('frontend/images/railtel-logo.png')}}" /></a>
                </span>
            </center>
            <center>
                <b><span style="font-size: 9pt">Developed And Maintained By</span>
                    <a href="https://www.railtel.in/"><span style="color: #2212ff; font-size: 9pt">Railtel</span></a></b>
            </center>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="{{ asset('backend/assets/libs/jquery/jquery.min.js') }}" defer></script>
    <script src="{{ asset('backend/assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>

    <script>
        class StreamManager {
            constructor() {
                this.players = new Map();
                this.retryAttempts = new Map();
                this.maxRetries = 3;
                this.retryDelay = 5000;
            }

            initialize() {
                document.addEventListener("visibilitychange", () => {
                    if (document.hidden) {
                        this.stopAllStreams();
                    } else {
                        this.loadAllStreams();
                    }
                });

                window.addEventListener('online', () => this.loadAllStreams());
                window.addEventListener('offline', () => this.stopAllStreams());
            }

            initializePlayer(linkId, channel, url) {
                const video = document.getElementById(`video_${linkId}_${channel}`);
                const statusElement = document.getElementById(`status_${linkId}_${channel}`);
                const errorElement = document.getElementById(`error_${linkId}_${channel}`);
                const playerId = `${linkId}_${channel}`;

                // Clear existing player if any
                this.destroyPlayer(playerId);

                if (!video || !url) {
                    console.error('Missing required elements for stream initialization');
                    return;
                }

                try {
                    if (Hls.isSupported()) {
                       
                        const hls = new Hls({
 maxBufferLength: 60,
  maxBufferSize: 60 * 1000 * 1000,
  liveSyncDuration: 3,
  liveMaxLatencyDuration: 10,
  enableWorker: true,
  lowLatencyMode: true
});

                        hls.loadSource(url);
                        hls.attachMedia(video);
                        this.players.set(playerId, hls);

                        hls.on(Hls.Events.MANIFEST_PARSED, () => {
                            statusElement.textContent = 'Live';
                            statusElement.style.backgroundColor = 'rgba(40, 167, 69, 0.7)';
                            errorElement.style.display = 'none';
                            video.play().catch(console.error);
                        });

                        hls.on(Hls.Events.ERROR, (event, data) => {
                            this.handleHLSError(data, playerId, url);
                        });

                    } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
                        video.src = url;
                        video.addEventListener('loadedmetadata', () => {
                            statusElement.textContent = 'Live';
                            statusElement.style.backgroundColor = 'rgba(40, 167, 69, 0.7)';
                            video.play().catch(console.error);
                        });
                    }
                } catch (error) {
                    console.error(`Stream initialization error:`, error);
                    this.showError(playerId);
                }
            }

            handleHLSError(data, playerId, url) {
                if (data.fatal) {
                    const attempts = this.retryAttempts.get(playerId) || 0;

                    if (attempts < this.maxRetries) {
                        this.retryAttempts.set(playerId, attempts + 1);
                        setTimeout(() => {
                            console.log(`Retrying stream ${playerId}, attempt ${attempts + 1}`);
                            this.initializePlayer(...playerId.split('_'), url);
                        }, this.retryDelay);
                    } else {
                        this.showError(playerId);
                    }
                }
            }

            showError(playerId) {
                const [linkId, channel] = playerId.split('_');
                const errorElement = document.getElementById(`error_${linkId}_${channel}`);
                const statusElement = document.getElementById(`status_${linkId}_${channel}`);

                if (errorElement && statusElement) {
                    errorElement.style.display = 'flex';
                    statusElement.textContent = 'Offline';
                    statusElement.style.backgroundColor = 'rgba(220, 53, 69, 0.7)';
                }
            }

            destroyPlayer(playerId) {
                const player = this.players.get(playerId);
                if (player) {
                    player.destroy();
                    this.players.delete(playerId);
                }
            }

            stopAllStreams() {
                this.players.forEach((player, playerId) => {
                    this.destroyPlayer(playerId);
                });
                this.retryAttempts.clear();
            }

            loadAllStreams() {
                @foreach($links as $link)
                for (let i = 1; i <= {{ $link -> channel }}; i++) {
                    const streamUrl = document.getElementById(`stream_url_{{ $link->id }}_${i}`).value;
                    this.initializePlayer('{{ $link->id }}', i, streamUrl);
                }
                @endforeach
            }
        }

        // Initialize stream manager
        const streamManager = new StreamManager();

        // Start streams when page loads
        window.addEventListener('load', () => {
            streamManager.initialize();
            streamManager.loadAllStreams();
        });

        // Function to retry individual streams
        function retryStream(linkId, channel, url) {
            streamManager.retryAttempts.delete(`${linkId}_${channel}`);
            streamManager.initializePlayer(linkId, channel, url);
        }
    </script>
</body>

</html>