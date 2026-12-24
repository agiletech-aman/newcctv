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

        body { color: var(--text-color); background-color: var(--background-color); }
        .hero-spacing { padding: 1.5rem 1rem; }

        .btn.back-home { background: #fff; border: 1px solid #ddd; padding: 0.5rem 1rem; border-radius: 4px; }

        /* ── Layout: sidebar + main ── */
        .live-layout { display: flex; gap: 1rem; align-items: flex-start; }

        .sidebar {
            width: 260px;
            flex-shrink: 0;
            background: var(--card-background);
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            max-height: calc(100vh - 140px);
            overflow-y: auto;
            position: sticky;
            top: 1rem;
            transition: width 0.25s ease, opacity 0.25s ease;
        }

        .sidebar.collapsed {
            width: 0;
            opacity: 0;
            overflow: hidden;
            padding: 0;
            margin: 0;
            box-shadow: none;
        }

        .sidebar-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
            padding: 0.75rem;
            border-bottom: 1px solid #eee;
            position: sticky;
            top: 0;
            background: var(--card-background);
            z-index: 2;
        }

        .sidebar-tab-btn {
            padding: 0.35rem 0.75rem;
            border: 1px solid var(--primary-color);
            border-radius: 5px;
            background: #fff;
            color: var(--primary-color);
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
        }

        .sidebar-tab-btn.active {
            background: var(--primary-color);
            color: #fff;
        }

        .sidebar-cam-list { display: none; padding: 0.5rem 0; }
        .sidebar-cam-list.active { display: block; }

        .sidebar-cam-item {
            padding: 0.5rem 1rem;
            font-size: 0.85rem;
            cursor: pointer;
            border-left: 3px solid transparent;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }
        .sidebar-cam-item:hover { background: #f5f8fb; }
        .sidebar-cam-item.active-cam { border-left-color: var(--primary-color); background: #eaf2ff; font-weight: 600; }

        .status-dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
        .status-dot.online { background: #28a745; }
        .status-dot.offline { background: #dc3545; }

        .main-content { flex: 1; min-width: 0; }

        /* Sidebar toggle button */
        .sidebar-toggle-btn {
            position: fixed;
            left: 0;
            top: 50%;
            transform: translateY(-50%);
            z-index: 50;
            background: var(--primary-color);
            color: #fff;
            border: none;
            padding: 0.6rem 0.4rem;
            border-radius: 0 6px 6px 0;
            cursor: pointer;
            font-size: 0.9rem;
            box-shadow: 2px 0 6px rgba(0,0,0,0.2);
        }
        .sidebar-toggle-btn:hover { background: var(--primary-hover); }

        .nvr-panel { display: none; }
        .nvr-panel.active { display: block; }

        .camera-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; }
        @media (max-width: 900px) { .camera-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 576px) { .camera-grid { grid-template-columns: 1fr; } }

        .camera-container {
            background: var(--card-background);
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            padding: 0.75rem;
            transition: box-shadow 0.3s;
        }
        .camera-container.highlight-cam { box-shadow: 0 0 0 3px var(--primary-color); }

        .video-container { position: relative; aspect-ratio: 16/9; background: #000; border-radius: 4px; overflow: hidden; }
        .stream-iframe { width: 100%; height: 100%; border: none; display: block; }

        .cam-page { display: none; }
        .cam-page.active { display: contents; }

        .pagination-bar { display: flex; align-items: center; justify-content: center; gap: 0.5rem; margin-top: 1.25rem; flex-wrap: wrap; }
        .page-btn { min-width: 2.2rem; padding: 0.35rem 0.7rem; border: 1px solid #ccc; border-radius: 4px; background: #fff; cursor: pointer; font-size: 0.85rem; }
        .page-btn:hover, .page-btn.active { background: var(--primary-color); color: #fff; border-color: var(--primary-color); }

        .page-nav-btn { display: inline-flex; align-items: center; gap: 0.3rem; padding: 0.35rem 0.85rem; border: 1px solid var(--primary-color); border-radius: 4px; background: #fff; color: var(--primary-color); font-size: 0.85rem; font-weight: 600; cursor: pointer; }
        .page-nav-btn:hover:not(:disabled) { background: var(--primary-color); color: #fff; }
        .page-nav-btn:disabled { opacity: 0.4; cursor: not-allowed; border-color: #ccc; color: #999; }
        .page-info { font-size: 0.85rem; color: #555; padding: 0 0.25rem; }

        footer { margin-top: 2rem; padding: 1rem; background: var(--card-background); border-top: 1px solid #ddd; }

        @media (max-width: 768px) {
            .live-layout { flex-direction: column; }
            .sidebar { width: 100%; max-height: 300px; position: static; }
            .sidebar.collapsed { width: 100%; height: 0; }
            .sidebar-toggle-btn { top: auto; bottom: 10px; left: 10px; border-radius: 6px; }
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

    <button class="sidebar-toggle-btn" id="sidebarToggleBtn" onclick="toggleSidebar()" title="Hide/Show camera list">
        <i class="fa fa-bars"></i>
    </button>

    <main class="hero-spacing">
        <div class="container-fluid">
            @if(Auth::user()->hasAnyRole(['SuperAdmin', 'CorporateOffice', 'Railtel', 'RegionalManager']))
            <a href="{{ route('cwc.region') }}" class="flaot-right btn back-home mb-3">
                <span><i class="fa fa-arrow-left" aria-hidden="true"></i></span> Back to Regions
            </a>
            @endif

            @php
            $groupedLinks = $links->groupBy('nvr_dvr');
            @endphp

            <div class="live-layout">

                {{-- ── LEFT SIDEBAR: NVR tabs + camera list ── --}}
                <div class="sidebar" id="sidebar">
                    <div class="sidebar-tabs" id="sidebarTabs">
                        @php $sIdx = 0; @endphp
                        @foreach ($groupedLinks as $nvr => $nvrLinks)
                        @foreach ($nvrLinks as $link)
                        <button class="sidebar-tab-btn {{ $sIdx === 0 ? 'active' : '' }}"
                            id="sidetab_{{ $link->id }}"
                            onclick="switchSidebarTab('{{ $link->id }}', {{ $sIdx }})">
                            NVR {{ $sIdx + 1 }}
                        </button>
                        @php $sIdx++; @endphp
                        @endforeach
                        @endforeach
                    </div>

                    @php $sIdx = 0; $panelIdx2 = 0; @endphp
                    @foreach ($groupedLinks as $nvr => $nvrLinks)
                    @foreach ($nvrLinks as $link)
                    <div class="sidebar-cam-list {{ $sIdx === 0 ? 'active' : '' }}" id="camlist_{{ $link->id }}">
                        @for ($ch = 1; $ch <= intval($link->channel); $ch++)
                            @php
                                $isOnline = ($deviceStatus[$link->id] ?? false) && isset($channelNames[$link->id][$ch]);
                                $camLabel = $isOnline ? $channelNames[$link->id][$ch] : 'Channel ' . $ch;
                            @endphp
                            <div class="sidebar-cam-item" id="sidecam_{{ $link->id }}_{{ $ch }}"
                                onclick="jumpToCamera('{{ $link->id }}', {{ $ch }}, {{ $panelIdx2 }})">
                                <!-- <span class="status-dot {{ $isOnline ? 'online' : 'offline' }}"></span> -->
                                <span>{{ $camLabel }}</span>
                            </div>
                        @endfor
                    </div>
                    @php $sIdx++; $panelIdx2++; @endphp
                    @endforeach
                    @endforeach
                </div>

                {{-- ── MAIN CONTENT: NVR panels ── --}}
                <div class="main-content">
                    @php $panelIndex = 0; @endphp
                    @foreach ($groupedLinks as $nvr => $nvrLinks)
                    @foreach ($nvrLinks as $link)
                    @php
                        $channels = range(1, intval($link->channel));
                        $pages = array_chunk($channels, 9);
                        $totalPg = count($pages);
                    @endphp

                    <div class="nvr-panel {{ $panelIndex === 0 ? 'active' : '' }}" id="panel_{{ $link->id }}">
                        <h4 class="mb-3">NVR {{ $panelIndex + 1 }}</h4>

                        <div class="camera-grid">
                            @foreach ($pages as $pgIdx => $pageChs)
                            <div class="cam-page {{ $pgIdx === 0 ? 'active' : '' }}"
                                id="campage_{{ $link->id }}_{{ $pgIdx }}"
                                data-link="{{ $link->id }}" data-page="{{ $pgIdx }}">

                                @foreach ($pageChs as $channel)
                                @php
                                    $isOnline = ($deviceStatus[$link->id] ?? false) && isset($channelNames[$link->id][$channel]);
                                    $camLabel = $isOnline ? $channelNames[$link->id][$channel] : 'Channel ' . $channel;
                                @endphp
                                <div class="camera-container" id="camcard_{{ $link->id }}_{{ $channel }}">
                                    <h6 class="mb-2">{{ $camLabel }}</h6>
                                    <div class="video-container">
                                        <iframe
                                            class="stream-iframe"
                                            data-src="{{ route('stream.view', ['id' => $link->id, 'channel' => $channel]) }}"
                                            src="{{ $pgIdx === 0 && $panelIndex === 0 ? route('stream.view', ['id' => $link->id, 'channel' => $channel]) : 'about:blank' }}"
                                            loading="lazy"
                                            title="{{ $camLabel }} Stream">
                                        </iframe>
                                    </div>
                                </div>
                                @endforeach
                            </div>
                            @endforeach
                        </div>

                        @if ($totalPg > 1)
                        <div class="pagination-bar" id="pgbar_{{ $link->id }}" data-total="{{ $totalPg }}" data-link="{{ $link->id }}">
                            <button class="page-nav-btn" id="prev_{{ $link->id }}" onclick="navigatePage('{{ $link->id }}', 'prev')" disabled>
                                <i class="fa fa-chevron-left"></i> Prev
                            </button>
                            @for ($p = 0; $p < $totalPg; $p++)
                                <button class="page-btn {{ $p === 0 ? 'active' : '' }}" id="pgbtn_{{ $link->id }}_{{ $p }}"
                                    onclick="gotoPage('{{ $link->id }}', {{ $p }})">{{ $p + 1 }}</button>
                            @endfor
                            <button class="page-nav-btn" id="next_{{ $link->id }}" onclick="navigatePage('{{ $link->id }}', 'next')" {{ $totalPg <= 1 ? 'disabled' : '' }}>
                                Next <i class="fa fa-chevron-right"></i>
                            </button>
                            <span class="page-info" id="pageinfo_{{ $link->id }}">Page 1 of {{ $totalPg }}</span>
                        </div>
                        @endif
                    </div>
                    @php $panelIndex++; @endphp
                    @endforeach
                    @endforeach
                </div>

            </div>
        </div>
    </main>

    <footer>
        <div class="p-4">
            <center>
                <span style="background-color: #fff;">
                    <a href="#"><img width="86" height="50" alt="" style="width: 56px; height: auto" src="{{ asset('frontend/images/railtel-logo.png') }}" /></a>
                </span>
            </center>
            <center>
                <b><span style="font-size: 9pt">Developed And Maintained By</span>
                    <a href="https://www.railtel.in/"><span style="color: #2212ff; font-size: 9pt">Railtel</span></a></b>
            </center>
        </div>
    </footer>

    <script>
        /* ── Sidebar tab switch: shows that NVR's camera list AND switches main panel ── */
        function switchSidebarTab(linkId, tabIdx) {
            document.querySelectorAll('.sidebar-tab-btn').forEach(b => b.classList.remove('active'));
            document.getElementById(`sidetab_${linkId}`).classList.add('active');

            document.querySelectorAll('.sidebar-cam-list').forEach(l => l.classList.remove('active'));
            document.getElementById(`camlist_${linkId}`).classList.add('active');

            document.querySelectorAll('.nvr-panel').forEach(p => {
                if (p.id !== `panel_${linkId}`) {
                    p.querySelectorAll('.stream-iframe').forEach(f => f.src = 'about:blank');
                }
                p.classList.toggle('active', p.id === `panel_${linkId}`);
            });

            const activePanel = document.getElementById(`panel_${linkId}`);
            const activePage = activePanel ? activePanel.querySelector('.cam-page.active') : null;
            if (activePage) loadPageIframes(activePage);
        }

        /* ── Click sidebar camera → switch tab + panel + jump to page + highlight ── */
        function jumpToCamera(linkId, channel, panelIndex) {
            switchSidebarTab(linkId, panelIndex);

            const pageIdx = Math.floor((channel - 1) / 9);
            gotoPage(linkId, pageIdx);

            document.querySelectorAll('.sidebar-cam-item').forEach(el => el.classList.remove('active-cam'));
            const sideItem = document.getElementById(`sidecam_${linkId}_${channel}`);
            if (sideItem) sideItem.classList.add('active-cam');

            document.querySelectorAll('.camera-container').forEach(el => el.classList.remove('highlight-cam'));
            const card = document.getElementById(`camcard_${linkId}_${channel}`);
            if (card) {
                card.classList.add('highlight-cam');
                card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                setTimeout(() => card.classList.remove('highlight-cam'), 2500);
            }
        }

        /* ── Toggle sidebar visibility (fullscreen camera view) ── */
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const btn = document.getElementById('sidebarToggleBtn');
            sidebar.classList.toggle('collapsed');
            const icon = btn.querySelector('i');
            if (sidebar.classList.contains('collapsed')) {
                icon.classList.remove('fa-bars');
                icon.classList.add('fa-chevron-right');
            } else {
                icon.classList.remove('fa-chevron-right');
                icon.classList.add('fa-bars');
            }
        }

        /* ── Camera Pagination — go to a specific page ── */
        function gotoPage(linkId, pageIdx) {
            const panel = document.getElementById(`panel_${linkId}`);
            if (!panel) return;

            const currentPage = panel.querySelector('.cam-page.active');
            if (currentPage) {
                currentPage.querySelectorAll('.stream-iframe').forEach(f => f.src = 'about:blank');
                currentPage.classList.remove('active');
            }

            const targetPage = document.getElementById(`campage_${linkId}_${pageIdx}`);
            if (targetPage) {
                targetPage.classList.add('active');
                loadPageIframes(targetPage);
            }

            const pgbar = document.getElementById(`pgbar_${linkId}`);
            if (pgbar) {
                updatePaginationControls(linkId, pageIdx, parseInt(pgbar.dataset.total));
            }
        }

        function navigatePage(linkId, direction) {
            const pgbar = document.getElementById(`pgbar_${linkId}`);
            if (!pgbar) return;
            const total = parseInt(pgbar.dataset.total);
            const activeBtn = pgbar.querySelector('.page-btn.active');
            if (!activeBtn) return;
            const currentIdx = parseInt(activeBtn.id.split('_').pop());
            const newIdx = direction === 'prev' ? currentIdx - 1 : currentIdx + 1;
            if (newIdx < 0 || newIdx >= total) return;
            gotoPage(linkId, newIdx);
        }

        function updatePaginationControls(linkId, pageIdx, total) {
            const pgbar = document.getElementById(`pgbar_${linkId}`);
            if (pgbar) {
                pgbar.querySelectorAll('.page-btn').forEach(b => {
                    const idx = parseInt(b.id.split('_').pop());
                    b.classList.toggle('active', idx === pageIdx);
                });
            }
            const prevBtn = document.getElementById(`prev_${linkId}`);
            if (prevBtn) prevBtn.disabled = pageIdx === 0;
            const nextBtn = document.getElementById(`next_${linkId}`);
            if (nextBtn) nextBtn.disabled = pageIdx === total - 1;
            const info = document.getElementById(`pageinfo_${linkId}`);
            if (info) info.textContent = `Page ${pageIdx + 1} of ${total}`;
        }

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