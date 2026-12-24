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

    <!-- Stylesheets -->
    <link href="{{ asset('frontend/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('frontend/css/style.css') }}" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" rel="stylesheet">

    <style>
        :root {
            --primary-color: #007bff;
            --background-color: #f5f5f5;
            --card-background: #ffffff;
            --text-color: #333333;
        }

        body {
            color: var(--text-color);
            background-color: var(--background-color);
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

        .stream-iframe {
            width: 100%;
            height: 100%;
            border: none;
        }

        .btn.back-home {
            background: #fff;
            border: 1px solid #ddd;
            padding: 0.5rem 1rem;
            border-radius: 4px;
        }

        .hero-spacing {
            padding: 2rem 1rem;
        }

        @media (max-width: 768px) {
            .hero-spacing {
                padding: 1rem 0.5rem;
            }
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
                            <span><i class="fa fa-home" aria-hidden="true"></i></span> Logout
                        </a>
                    </h3>
                </div>
            </div>
        </div>
    </div>

    <main class="hero-spacing">
        <div class="container-fluid">
            @foreach ($links->groupBy('nvr_dvr') as $nvr => $nvrLinks)
            <section class="mb-5">
               @foreach ($nvrLinks as $key=>$link)
                     <!--<h3 class="mb-4">{{ $nvr }} {{ $key+1 }} </h3>-->
                     <h3 class="mb-4">NVR {{ $key+1 }} </h3>
                <div class="row">
                    
                        @for ($channel = 1; $channel <= intval($link->channel); $channel++)
                            <div class="col-md-6 col-lg-4 col-xl-3">
                                <div class="camera-container p-3">
                                    <h5 class="mb-3">Camera {{ $channel }}</h5>
                                    <div class="video-container">
                                        <iframe 
                                            class="stream-iframe"
                                            src="{{ route('stream.view', ['id' => $link->id, 'channel' => $channel]) }}"
                                            loading="lazy"
                                            title="Camera {{ $channel }} Stream">
                                        </iframe>
                                    </div>
                                </div>
                            </div>
                        @endfor
                   
                </div>
                 @endforeach
            </section>
            @endforeach
        </div>
    </main>

    <footer>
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
</body>
</html>