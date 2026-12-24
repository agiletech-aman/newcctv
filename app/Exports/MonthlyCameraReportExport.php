<?php

namespace App\Exports;

    use App\Models\LiveStream;
    use App\Models\LiveStreamDailySnapshot;
    use Carbon\Carbon;
    use Carbon\CarbonPeriod;
    use Illuminate\Support\Collection;
    use Maatwebsite\Excel\Concerns\FromCollection;
    use Maatwebsite\Excel\Concerns\WithHeadings;
    use Maatwebsite\Excel\Concerns\WithEvents;
    use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
    use Maatwebsite\Excel\Events\AfterSheet;
    use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
    use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

    class MonthlyCameraReportExport implements FromCollection, WithHeadings, WithEvents, WithStrictNullComparison
    {
        protected $region;
        protected $warehouse;
        protected $dateFrom;
        protected $dateTo;
        protected $dates;
        protected string $snapshotModel = LiveStreamDailySnapshot::class;

        public function __construct($region = null, $warehouse = null, $dateFrom = null, $dateTo = null)
        {
            $this->region = $region;
            $this->warehouse = $warehouse;
            $this->dateFrom = $dateFrom
                ? Carbon::parse($dateFrom)->toDateString()
                : Carbon::today()->subDays(29)->toDateString();
            $this->dateTo = $dateTo
                ? Carbon::parse($dateTo)->toDateString()
                : Carbon::today()->toDateString();

            $this->dates = collect(CarbonPeriod::create($this->dateFrom, $this->dateTo))
                ->map(fn(object $date) => $date->toDateString())
                ->values();
        }

        public function collection()
        {
            $streams = LiveStream::query()
                ->when($this->region, fn($q) => $q->where('ro_name', $this->region))
                ->when($this->warehouse, fn($q) => $q->where('wh_name', $this->warehouse))
                ->orderBy('ro_name')
                ->orderBy('wh_name')
                ->get();

            $snapshotModel = $this->snapshotModel;

            $snapshots = $snapshotModel::whereDate('snapshot_date', '>=', $this->dateFrom)
                ->whereDate('snapshot_date', '<=', $this->dateTo)
                ->get()
                ->keyBy(function ($row) {
                    return $row->live_stream_id . '_' . Carbon::parse($row->snapshot_date)->toDateString();
                });

            $rows = new Collection();
            $warehouseGroups = $streams->groupBy('wh_name')->values();

            foreach ($warehouseGroups as $index => $warehouseStreams) {
                $firstStream = $warehouseStreams->first();
                $warehouseDuplicateCount = $warehouseStreams->count() ?: 0;
                $phaseCounts = $this->phaseCountsForWarehouse($firstStream->wh_name);
                $phaseTotal = $phaseCounts['ph1'] + $phaseCounts['ph2'] + $phaseCounts['ph3'];
                $row = [
                    $index + 1,
                    $firstStream->ro_name,
                    $firstStream->wh_name,
                    $warehouseDuplicateCount,
                    $phaseCounts['ph1'],
                    $phaseCounts['ph2'],
                    $phaseCounts['ph3'],
                    $phaseTotal,
                    $firstStream->static_ip,
                    !empty($firstStream->wh_slug)
                        ? 'https://new.cwcnewcctv.in/links/' . $firstStream->wh_slug
                        : '',
                ];

                foreach ($this->dates as $date) {
                    $total = 0;
                    $online = 0;
                    $offline = 0;

                    foreach ($warehouseStreams as $stream) {
                        $key = $stream->id . '_' . $date;
                        $snapshot = $snapshots->get($key);
                        $counts = $this->cameraCountsForSnapshot($snapshot, $stream->channel);

                        $total += (int) $counts['total'];
                        $online += (int) $counts['online'];
                        $offline += (int) $counts['offline'];
                    }

                    $row[] = $total;
                    $row[] = $online;
                    $row[] = $offline;
                }

                $rows->push($row);
            }

            return $rows;
        }

        private function cameraCountsForSnapshot($snapshot, $channel): array
        {
            $snapshotTotal = (int) ($snapshot?->total_cameras ?? 0);

            if ($snapshotTotal > 0) {
                return [
                    'total' => $snapshotTotal,
                    'online' => (int) ($snapshot?->online_cameras ?? 0),
                    'offline' => (int) ($snapshot?->offline_cameras ?? 0),
                ];
            }

            $channelTotal = (int) ($channel ?? 0);

            return [
                'total' => $channelTotal,
                'online' => 0,
                'offline' => $channelTotal,
            ];
        }

        private function phaseCountsForWarehouse(?string $warehouse): array
        {
            $counts = $this->warehousePhaseCounts();
            [$ph1, $ph2, $ph3] = $counts[$warehouse] ?? [0, 0, 0];

            return [
                'ph1' => $ph1,
                'ph2' => $ph2,
                'ph3' => $ph3,
            ];
        }

        private function warehousePhaseCounts(): array
        {
            return [
                'ABOHAR-I' => [33, 32, 32],
                'ADILABAD' => [23, 22, 22],
                'ADONI' => [25, 24, 24],
                'AKOLA-I' => [31, 30, 30],
                'AKOLA-II(PEG)' => [35, 34, 34],
                'AMBERNATH-I' => [13, 12, 12],
                'ANAND' => [9, 8, 8],
                'ASKA(PEG)' => [13, 12, 12],
                'ASSANDH' => [27, 26, 26],
                'BAHRAICH' => [15, 14, 14],
                'BALAGHAT(PEG)' => [23, 22, 22],
                'BALASORE II' => [13, 12, 12],
                'BALASORE(PEG)' => [7, 6, 6],
                'BALJITPARA(PEG)' => [13, 12, 12],
                'BALLIA' => [29, 28, 28],
                'BANDA' => [11, 10, 10],
                'BANG-I/APMC/YESHWANTPURA' => [29, 28, 28],
                'BARAN' => [59, 58, 58],
                'BARGARH-I' => [31, 30, 30],
                'BARHI' => [29, 28, 28],
                'BARODA-I' => [23, 22, 22],
                'BASTI' => [51, 50, 50],
                'BATHINDA (PEG)' => [55, 54, 54],
                'BELGAUM' => [9, 8, 8],
                'BERHAMPORE(PEG)' => [27, 16, 26],
                'BERHAMPUR' => [21, 20, 20],
                'BETTIAH(PEG)' => [15, 14, 14],
                'BHADOHI' => [25, 24, 24],
                'BHARATPUR' => [15, 14, 14],
                'BHATAPARA-I (PEG)' => [41, 40, 40],
                'BHATAPARA-II' => [35, 34, 34],
                'BHIND(PEG)' => [19, 18, 18],
                'BHOGPUR' => [19, 18, 18],
                'BHOPAL-I' => [31, 31, 32],
                'BIBIPUR (JIND)' => [13, 12, 12],
                'BIDAR' => [23, 22, 22],
                'BIJNORE' => [31, 30, 30],
                'BIKANER-I' => [37, 36, 36],
                'BIKANER-II' => [47, 46, 46],
                'BILASPUR-I' => [33, 32, 32],
                'BILASPUR-II(PEG)' => [29, 28, 28],
                'BISALPUR' => [17, 16, 16],
                'BODHAN(PEG)' => [63, 62, 62],
                'BOLANGIR(PEG)' => [25, 24, 24],
                'BURHANPUR-I' => [24, 23, 23],
                'CHANALON' => [15, 14, 14],
                'CHANDAUSI-I' => [65, 64, 64],
                'CHANDAUSI-II' => [15, 14, 14],
                'CHANDRAKONA ROAD(PEG)' => [39, 38, 38],
                'CHARKHI DADRI' => [27, 26, 26],
                'CHHINDWARA(PEG)' => [35, 34, 34],
                'CHIDAMBARAM' => [17, 16, 16],
                'CHIRGAON' => [11, 10, 10],
                'CHOMU' => [39, 38, 38],
                'CHOUDWAR' => [19, 18, 18],
                'CUDDALORE(PEG)' => [13, 12, 12],
                'DARBHANGA' => [5, 4, 4],
                'DAVANGERE' => [41, 40, 40],
                'DEHRA(PEG)' => [11, 10, 10],
                'DEOLI' => [27, 26, 26],
                'DHAMTARI' => [35, 34, 34],
                'DHARWAD' => [8, 2, 2],
                'DHUBRI' => [31, 30, 30],
                'DIMAPUR' => [15, 14, 14],
                'DRASS' => [5, 4, 4],
                'DUGGIRALA' => [27, 26, 26],
                'DUMARIAGANJ' => [13, 12, 12],
                'DURGACHAK' => [19, 18, 18],
                'EDATHALA,ALUVA' => [7, 6, 6],
                'ETAWAH' => [29, 28, 22],
                'FAIZABAD' => [11, 10, 10],
                'GADAG-I' => [23, 12, 12],
                'GADAG-II(PEG)' => [25, 22, 22],
                'GADWAL(PEG)' => [7, 6, 6],
                'GARDEN REACH' => [13, 12, 8],
                'GARSHANKAR' => [21, 20, 20],
                'GOLA GOKARNATH' => [25, 24, 24],
                'GONDIA-II(PEG)' => [19, 18, 18],
                'GUDIVADA' => [27, 26, 26],
                'GULBARGA-I' => [19, 18, 18],
                'GULBARGA-II' => [71, 70, 70],
                'GURDASPUR' => [13, 12, 12],
                'HANUMANGARH -I' => [37, 36, 36],
                'HANUMANGARH -II' => [55, 54, 54],
                'HARDOI(PEG)' => [59, 58, 58],
                'HAZARIBAGH' => [29, 22, 22],
                'HISSAR' => [26, 24, 24],
                'HOSHIARPUR' => [19, 18, 18],
                'HOSUR(PEG)' => [11, 10, 10],
                'HUBLI' => [27, 16, 16],
                'INDRI' => [23, 22, 22],
                'JAGADHARI' => [37, 36, 36],
                'JAHANGIRABAD-I' => [15, 14, 14],
                'JAHANGIRABAD-II' => [19, 18, 18],
                'JASPUR' => [25, 24, 24],
                'JATNI(PEG)' => [7, 6, 6],
                'JEYPORE' => [31, 30, 30],
                'JHUNJHUNU' => [37, 36, 36],
                'JORHAT-I' => [27, 26, 26],
                'JUNAGARH(PEG)' => [25, 24, 24],
                'KADAPA (Part-I)' => [19, 18, 18],
                'KAIKALUR' => [21, 20, 20],
                'KAITHAL' => [33, 32, 32],
                'KAKINADA' => [37, 36, 36],
                'KAKKANAD' => [5, 4, 4],
                'KAKKANCHERRY' => [3, 2, 2],
                'KALAMATI' => [17, 16, 16],
                'KANJIKODE/PALLAKAD' => [13, 12, 12],
                'KARACHIA' => [11, 10, 10],
                'KARIMNAGAR-I' => [23, 22, 22],
                'KARNAL-I' => [21, 20, 20],
                'KARNAL-III' => [83, 82, 82],
                'KASHIPUR-I' => [19, 24, 18],
                'KASHIPUR-II' => [13, 12, 12],
                'KATIHAR' => [7, 6, 6],
                'KATNI' => [25, 24, 24],
                'KENDUPALLI-I(PEG)' => [25, 24, 24],
                'KENDUPALLI-II(PEG)' => [25, 24, 24],
                'KHAGARIA(PEG)' => [15, 14, 14],
                'KHARAGPUR(PEG)' => [43, 42, 42],
                'KHATIMA' => [9, 8, 8],
                'KOKSARA(PEG)' => [5, 4, 4],
                'KOTPUTLI' => [11, 10, 10],
                'KUMBAKONAM' => [9, 17, 8],
                'KUNNAMTHANAM(PEG)' => [7, 6, 6],
                'LADWA' => [31, 30, 30],
                'MACHILIPATNAM' => [65, 64, 64],
                'MADHEPURA' => [9, 8, 8],
                'MADURAI-II' => [29, 28, 28],
                'MAKSI(PEG)' => [34, 33, 20],
                'MALANPUR' => [23, 22, 22],
                'MALDA(PEG)' => [21, 20, 20],
                'MANDI' => [11, 10, 10],
                'MANDI ADAMPUR' => [23, 22, 22],
                'MANDI GOBINDGARH(PEG)' => [13, 12, 12],
                'MANNARGUDI' => [61, 2, 2],
                'MANSA' => [29, 28, 28],
                'MARSHAGHAI(PEG)' => [13, 12, 12],
                'MAUNATH BHANJAN' => [21, 20, 20],
                'MEHABOOBNAGAR' => [3, 2, 2],
                'MIRAJ' => [13, 12, 12],
                'MIRAJ BD' => [19, 18, 92],
                'MOGA-I' => [31, 30, 30],
                'MOGA-II(PEG)' => [125, 124, 124],
                'MOGRA(GOARA)' => [9, 8, 8],
                'MOHALI' => [11, 14, 14],
                'MORENA-I' => [47, 46, 46],
                'MORENA-II(PEG)' => [49, 48, 48],
                'MUNGER' => [21, 20, 20],
                'MUZAFFAR NAGAR BD' => [0, 0, 0],
                'MUZAFFAR NAGAR-I' => [47, 46, 46],
                'NABARANGPUR(PEG)' => [25, 24, 24],
                'NABHA' => [19, 18, 18],
                'NABHA BD' => [153, 152, 152],
                'NADIAD' => [33, 32, 32],
                'NAGERCOIL' => [15, 14, 13],
                'NAINI(PEG)' => [37, 36, 36],
                'NANDIKOTKUR' => [13, 12, 12],
                'NANDYAL' => [29, 28, 28],
                'NARAINGARH' => [23, 22, 22],
                'NARGUND' => [25, 12, 12],
                'NARSINGHPUR-I(PEG)' => [5, 4, 4],
                'NARWANA' => [11, 10, 10],
                'NIDAMANUR' => [51, 50, 50],
                'NIZAMABAD' => [49, 48, 48],
                'ONGOLE' => [7, 6, 6],
                'PANIHATI' => [15, 12, 12],
                'PEDAKAKANI' => [9, 8, 8],
                'RAIGARH-I(PEG)' => [13, 12, 12],
                'RAIGARH-II(PEG)' => [25, 24, 24],
                'RAIPUR-IV' => [26, 25, 25],
                'RAJAHMUNDRY' => [41, 40, 40],
                'RAMPUR' => [39, 38, 33],
                'ROBERTSGANJ' => [13, 12, 12],
                'ROPAR(PEG)' => [25, 24, 24],
                'SAHARANPUR BD' => [85, 84, 84],
                'SANGLI' => [36, 35, 35],
                'SANWAR' => [7, 6, 6],
                'SARANGPUR' => [55, 54, 54],
                'SARGACHI(PEG)' => [23, 22, 22],
                'SARUL' => [39, 38, 38],
                'SEDAM' => [9, 8, 8],
                'SHAHGANJ' => [0, 0, 0],
                'SHAHJAHANPUR' => [61, 60, 60],
                'SHAMLI' => [7, 6, 6],
                'SHEOPURKALAN-I' => [23, 22, 22],
                'SHEOPURKALAN-II(PEG)' => [71, 70, 70],
                'SHIKARIPUR' => [11, 10, 10],
                'SIDDIPET' => [11, 10, 10],
                'SIKAR' => [19, 18, 18],
                'SINGANALLUR ACC AND ICD' => [25, 0, 0],
                'SIRHIND' => [27, 26, 26],
                'SIRSA' => [11, 10, 10],
                'SITAPURA-II' => [45, 43, 43],
                'SOHAGPUR' => [7, 6, 6],
                'SOLAN' => [9, 8, 8],
                'SONEPAT' => [29, 30, 30],
                'SONEPUR(PEG)' => [11, 10, 10],
                'SORBHOG' => [29, 28, 28],
                'SOUNDATTI' => [11, 10, 10],
                'SRI NAGAR(PEG)' => [13, 12, 12],
                'SRIGANGANAGAR-I' => [57, 56, 56],
                'SRIGANGANAGAR-II' => [39, 38, 38],
                'SRIMADHOPUR' => [27, 26, 26],
                'SUPAUL' => [10, 10, 10],
                'SURYAPET' => [11, 10, 10],
                'TADEPALLIGUDEM' => [85, 84, 84],
                'THANJAVUR' => [79, 78, 78],
                'THOOTHUKUDI CFS' => [9, 8, 8],
                'TOHANA(PEG)' => [29, 28, 28],
                'TRICHY' => [97, 96, 96],
                'TUMKUR/GUBBI' => [17, 16, 16],
                'UDUMALPET' => [11, 24, 16],
                'VADLAMUDI' => [15, 14, 14],
                'VADOD' => [21, 20, 20],
                'VIJAYWADA-II' => [16, 15, 15],
                'VIRUDHUNAGAR(PEG)' => [41, 40, 40],
                'YAVATMAL(PEG)' => [23, 22, 22],
                'ZANSKAR' => [5, 4, 4],
            ];
        }

        public function headings(): array
        {
            $row1 = ['Sl', 'Region', 'Warehouse', 'NVR/DVR', 'Phase 1', 'Phase 2', 'Phase 3', 'Total', 'Static IP', 'Website URL'];
            $row2 = ['', '', '', '', '', '', '', '', '', ''];

            foreach ($this->dates as $date) {
                $row1[] = Carbon::parse($date)->format('d-M-Y');
                $row1[] = '';
                $row1[] = '';

                $row2[] = 'Total Camera';
                $row2[] = 'Online Camera';
                $row2[] = 'Offline Camera';
            }

            return [$row1, $row2];
        }

        public function registerEvents(): array
        {
            return [
                AfterSheet::class => function (AfterSheet $event) {
                    $sheet = $event->sheet->getDelegate();

                    $sheet->mergeCells('A1:A2');
                    $sheet->mergeCells('B1:B2');
                    $sheet->mergeCells('C1:C2');
                    $sheet->mergeCells('D1:D2');
                    $sheet->mergeCells('E1:E2');
                    $sheet->mergeCells('F1:F2');
                    $sheet->mergeCells('G1:G2');
                    $sheet->mergeCells('H1:H2');
                    $sheet->mergeCells('I1:I2');
                    $sheet->mergeCells('J1:J2');

                    $startCol = 11;

                    foreach ($this->dates as $date) {
                        $col1 = Coordinate::stringFromColumnIndex($startCol);
                        $col2 = Coordinate::stringFromColumnIndex($startCol + 1);
                        $col3 = Coordinate::stringFromColumnIndex($startCol + 2);

                        $sheet->mergeCells($col1 . '1:' . $col3 . '1');

                        $sheet->getColumnDimension($col1)->setWidth(14);
                        $sheet->getColumnDimension($col2)->setWidth(14);
                        $sheet->getColumnDimension($col3)->setWidth(14);

                        $startCol += 3;
                    }

                    $highestColumn = $sheet->getHighestColumn();
                    $highestRow = $sheet->getHighestRow();

                    $sheet->getStyle("A1:{$highestColumn}2")->getFont()->setBold(true);
                    $sheet->getStyle("A1:{$highestColumn}2")->getAlignment()->setHorizontal('center');
                    $sheet->getStyle("A1:{$highestColumn}2")->getAlignment()->setVertical('center');

                    $sheet->getStyle("A1:{$highestColumn}{$highestRow}")
                        ->getBorders()
                        ->getAllBorders()
                        ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);

                    $sheet->getStyle("A1:{$highestColumn}{$highestRow}")
                        ->getAlignment()
                        ->setWrapText(true);

                    if ($highestRow >= 3) {
                        $sheet->getStyle("D3:H{$highestRow}")
                            ->getNumberFormat()
                            ->setFormatCode(NumberFormat::FORMAT_NUMBER);

                        $sheet->getStyle("K3:{$highestColumn}{$highestRow}")
                            ->getNumberFormat()
                            ->setFormatCode(NumberFormat::FORMAT_NUMBER);
                    }

                    foreach (range('A', 'J') as $col) {
                        $sheet->getColumnDimension($col)->setAutoSize(true);
                    }
                }
            ];
        }
    }
