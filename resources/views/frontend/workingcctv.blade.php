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

    <link href="{{ asset('frontend/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('frontend/css/style.css') }}" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css" rel="stylesheet">

    <style>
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

        @media (max-width: 768px) {
            .hero-spacing {
                padding: 1rem 0.5rem;
            }
        }

        /* ── Back Button ── */
        .btn.back-home {
            background: #fff;
            border: 1px solid #ddd;
            padding: 0.5rem 1rem;
            border-radius: 4px;
        }

        /* ── NVR Tab Buttons ── */
        .nvr-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
        }

        .nvr-tab-btn {
            padding: 0.5rem 1.25rem;
            border: 2px solid var(--primary-color);
            border-radius: 6px;
            background: #fff;
            color: var(--primary-color);
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            font-size: 0.9rem;
        }

        .nvr-tab-btn:hover {
            background: var(--primary-hover);
            color: #fff;
            border-color: var(--primary-hover);
        }

        .nvr-tab-btn.active {
            background: var(--primary-color);
            color: #fff;
        }

        /* ── NVR Panels ── */
        .nvr-panel {
            display: none;
        }

        .nvr-panel.active {
            display: block;
        }

        /* ── 3×3 Camera Grid ── */
        .camera-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1rem;
        }

        @media (max-width: 900px) {
            .camera-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 576px) {
            .camera-grid {
                grid-template-columns: 1fr;
            }
        }

        /* ── Camera Card ── */
        .camera-container {
            background: var(--card-background);
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            transition: transform 0.2s ease;
            padding: 0.75rem;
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
            display: block;
        }

        /* ── Pagination Pages ── */
        .cam-page {
            display: none;
        }

        .cam-page.active {
            display: contents;
            /* children participate in parent grid */
        }

        /* ── Pagination Bar ── */
        .pagination-bar {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            margin-top: 1.25rem;
            flex-wrap: wrap;
        }

        .page-btn {
            min-width: 2.2rem;
            padding: 0.35rem 0.7rem;
            border: 1px solid #ccc;
            border-radius: 4px;
            background: #fff;
            cursor: pointer;
            font-size: 0.85rem;
            transition: all 0.2s;
        }

        .page-btn:hover,
        .page-btn.active {
            background: var(--primary-color);
            color: #fff;
            border-color: var(--primary-color);
        }

        /* Prev / Next */
        .page-nav-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.35rem 0.85rem;
            border: 1px solid var(--primary-color);
            border-radius: 4px;
            background: #fff;
            color: var(--primary-color);
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }

        .page-nav-btn:hover:not(:disabled) {
            background: var(--primary-color);
            color: #fff;
        }

        .page-nav-btn:disabled {
            opacity: 0.4;
            cursor: not-allowed;
            border-color: #ccc;
            color: #999;
        }

        .page-info {
            font-size: 0.85rem;
            color: #555;
            padding: 0 0.25rem;
        }

        footer {
            margin-top: 2rem;
            padding: 1rem;
            background: var(--card-background);
            border-top: 1px solid #ddd;
        }

        /* Streaming notice */
        .global-stream-note {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 10px 14px;
            margin-bottom: 20px;
            background: #f0f8ff;
            border: 1px solid #dceaf5;
            border-radius: 6px;
            color: #526579;
            font-size: 13px;
            line-height: 1.5;
        }

        .global-stream-note i {
            flex-shrink: 0;
            color: #527da3;
        }

    </style>
</head>

<body>
    <header class="py-3">
        <div class="container text-center">
            <img src="{{ asset('frontend/images/logo-cwc.png') }}" alt="CWC Logo" class="img-fluid" loading="lazy">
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
        <div class="container-fluid">

                <!--Streaming Notice -->
                    <div class="global-stream-note">
                        <i class="fas fa-info-circle"></i>
                        <span>Live streaming quality, availability, and loading times may vary due to internet connectivity.</span>
                    </div>
            @if(Auth::user()->hasAnyRole(['SuperAdmin', 'CorporateOffice', 'Railtel', 'RegionalManager']))
            <a href="{{ route('cwc.region') }}" class="flaot-right btn back-home">
                <span><i class="fa fa-arrow-left" aria-hidden="true"></i></span> Back to Regions
            </a>
            @endif
            @php
            $groupedLinks = $links->groupBy('nvr_dvr');
            $tabIndex = 0;
            @endphp

            {{-- ── NVR Tab Buttons ── --}}
            <div class="nvr-tabs" id="nvrTabs">
                @foreach ($groupedLinks as $nvr => $nvrLinks)
                @foreach ($nvrLinks as $innerKey => $link)
                <button class="nvr-tab-btn {{ $tabIndex === 0 ? 'active' : '' }}"
                    onclick="switchNVR('panel_{{ $link->id }}', this)">
                    NVR {{ $tabIndex + 1 }}
                </button>
                @php $tabIndex++; @endphp
                @endforeach
                @endforeach
            </div>

            {{-- ── NVR Panels ── --}}
            @php $panelIndex = 0; @endphp
            @foreach ($groupedLinks as $nvr => $nvrLinks)
            @foreach ($nvrLinks as $innerKey => $link)
            @php
            $channels = range(1, intval($link->channel));
            $pages = array_chunk($channels, 9);
            $totalPg = count($pages);
            @endphp

            <div class="nvr-panel {{ $panelIndex === 0 ? 'active' : '' }}"
                id="panel_{{ $link->id }}">

                <h4 class="mb-3">NVR {{ $panelIndex + 1 }}</h4>

                {{-- Camera grid wrapper --}}
                <div class="camera-grid">

                    @foreach ($pages as $pgIdx => $pageChs)
                    <div class="cam-page {{ $pgIdx === 0 ? 'active' : '' }}"
                        id="campage_{{ $link->id }}_{{ $pgIdx }}"
                        data-link="{{ $link->id }}"
                        data-page="{{ $pgIdx }}">

                        @foreach ($pageChs as $channel)
                        <div class="camera-container">
                            <!-- <h6 class="mb-2">Camera {{ $channel }}</h6> -->
                             <h6 class="mb-2">
    {{ ($deviceStatus[$link->id] ?? false)
        ? ($channelNames[$link->id][$channel] ?? 'Channel '. $channel)
        : 'Channel '. $channel }}
</h6>
                            <div class="video-container">
                                <iframe
                                    class="stream-iframe"
                                    data-src="{{ route('stream.view', ['id' => $link->id, 'channel' => $channel]) }}"
                                    src="{{ $pgIdx === 0 && $panelIndex === 0 ? route('stream.view', ['id' => $link->id, 'channel' => $channel]) : 'about:blank' }}"
                                    loading="lazy"
                                    title="{{ (($deviceStatus[$link->id] ?? false) ? ($channelNames[$link->id][$channel] ?? $channel) : $channel) }} Stream">
                                </iframe>
                            </div>
                        </div>
                        @endforeach

                    </div>{{-- .cam-page --}}
                    @endforeach

                </div>{{-- .camera-grid --}}

                {{-- Pagination bar (only when > 9 cameras) --}}
                @if ($totalPg > 1)
                <div class="pagination-bar" id="pgbar_{{ $link->id }}" data-total="{{ $totalPg }}" data-link="{{ $link->id }}">

                    {{-- Previous --}}
                    <button class="page-nav-btn" id="prev_{{ $link->id }}"
                        onclick="navigatePage('{{ $link->id }}', 'prev')" disabled>
                        <i class="fa fa-chevron-left"></i> Prev
                    </button>

                    {{-- Numbered page buttons --}}
                    @for ($p = 0; $p < $totalPg; $p++)
                        <button class="page-btn {{ $p === 0 ? 'active' : '' }}"
                        id="pgbtn_{{ $link->id }}_{{ $p }}"
                        onclick="gotoPage('{{ $link->id }}', {{ $p }})">
                        {{ $p + 1 }}
                        </button>
                        @endfor

                        {{-- Next --}}
                        <button class="page-nav-btn" id="next_{{ $link->id }}"
                            onclick="navigatePage('{{ $link->id }}', 'next')"
                            {{ $totalPg <= 1 ? 'disabled' : '' }}>
                            Next <i class="fa fa-chevron-right"></i>
                        </button>

                        <span class="page-info" id="pageinfo_{{ $link->id }}">Page 1 of {{ $totalPg }}</span>

                </div>
                @endif

            </div>{{-- .nvr-panel --}}

            @php $panelIndex++; @endphp
            @endforeach
            @endforeach

        </div>
    </main>

    <footer>
        <div class="p-4">
            <center>
                <span style="background-color: #fff;">
                    <a href="#"><img width="86" height="50" alt="" style="width: 56px; height: auto"
                            src="{{ asset('frontend/images/railtel-logo.png') }}" /></a>
                </span>
            </center>
            <center>
                <b><span style="font-size: 9pt">Developed And Maintained By</span>
                    <a href="https://www.railtel.in/"><span style="color: #2212ff; font-size: 9pt">Railtel</span></a></b>
            </center>
        </div>
    </footer>

    <script>
        /* ─────────────────────────────────────────
           NVR Tab Switching
        ───────────────────────────────────────── */
        function switchNVR(panelId, btn) {
            // Blank iframes in current active panel to stop streams
            const currentPanel = document.querySelector('.nvr-panel.active');
            if (currentPanel) {
                currentPanel.querySelectorAll('.stream-iframe').forEach(f => {
                    f.src = 'about:blank';
                });
                currentPanel.classList.remove('active');
            }

            // Deactivate all tab buttons
            document.querySelectorAll('.nvr-tab-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');

            // Activate new panel
            const panel = document.getElementById(panelId);
            if (!panel) return;
            panel.classList.add('active');

            // Reset to first page and load its iframes
            const pages = panel.querySelectorAll('.cam-page');
            pages.forEach((p, i) => p.classList.toggle('active', i === 0));

            // Reset pagination controls to page 0
            const pgbar = panel.querySelector('.pagination-bar');
            if (pgbar) {
                const linkId = pgbar.dataset.link;
                updatePaginationControls(linkId, 0, parseInt(pgbar.dataset.total));
            }

            loadPageIframes(panel.querySelector('.cam-page.active'));
        }

        /* ─────────────────────────────────────────
           Camera Pagination — go to a specific page
        ───────────────────────────────────────── */
        function gotoPage(linkId, pageIdx) {
            const panel = document.querySelector('.nvr-panel.active');
            if (!panel) return;

            // Blank iframes on current page
            const currentPage = panel.querySelector('.cam-page.active');
            if (currentPage) {
                currentPage.querySelectorAll('.stream-iframe').forEach(f => f.src = 'about:blank');
                currentPage.classList.remove('active');
            }

            // Activate target page and load iframes
            const targetPage = document.getElementById(`campage_${linkId}_${pageIdx}`);
            if (targetPage) {
                targetPage.classList.add('active');
                loadPageIframes(targetPage);
            }

            // Update all pagination controls
            const pgbar = document.getElementById(`pgbar_${linkId}`);
            if (pgbar) {
                updatePaginationControls(linkId, pageIdx, parseInt(pgbar.dataset.total));
            }
        }

        /* ─────────────────────────────────────────
           Prev / Next Navigation
        ───────────────────────────────────────── */
        function navigatePage(linkId, direction) {
            const pgbar = document.getElementById(`pgbar_${linkId}`);
            if (!pgbar) return;

            const total = parseInt(pgbar.dataset.total);
            const activeBtn = pgbar.querySelector('.page-btn.active');
            if (!activeBtn) return;

            // Derive current page index from button id: pgbtn_{linkId}_{idx}
            const currentIdx = parseInt(activeBtn.id.split('_').pop());
            const newIdx = direction === 'prev' ? currentIdx - 1 : currentIdx + 1;

            if (newIdx < 0 || newIdx >= total) return;
            gotoPage(linkId, newIdx);
        }

        /* ─────────────────────────────────────────
           Update numbered btns + Prev/Next + page info
        ───────────────────────────────────────── */
        function updatePaginationControls(linkId, pageIdx, total) {
            // Numbered buttons
            const pgbar = document.getElementById(`pgbar_${linkId}`);
            if (pgbar) {
                pgbar.querySelectorAll('.page-btn').forEach(b => {
                    const idx = parseInt(b.id.split('_').pop());
                    b.classList.toggle('active', idx === pageIdx);
                });
            }

            // Prev button
            const prevBtn = document.getElementById(`prev_${linkId}`);
            if (prevBtn) prevBtn.disabled = pageIdx === 0;

            // Next button
            const nextBtn = document.getElementById(`next_${linkId}`);
            if (nextBtn) nextBtn.disabled = pageIdx === total - 1;

            // Page info label
            const info = document.getElementById(`pageinfo_${linkId}`);
            if (info) info.textContent = `Page ${pageIdx + 1} of ${total}`;
        }

        /* ─────────────────────────────────────────
           Lazy-load iframes on a given page
        ───────────────────────────────────────── */
        function loadPageIframes(page) {
            if (!page) return;
            page.querySelectorAll('.stream-iframe').forEach(f => {
                const src = f.getAttribute('data-src');
                if (src && f.src !== src) f.src = src;
            });
        }
    </script>
</body>

</html>