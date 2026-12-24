<?php

namespace App\Http\Controllers;

use App\Models\EducationalModule;
use App\Models\EmergencyHotline;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class LandingController extends Controller
{
    public function __invoke(): Response
    {
        $modules = [];
        $hotlines = [];
        $totalTopicsCount = 0;
        $dataLoadError = false;

        try {
            $moduleModels = EducationalModule::query()
                ->select(['id', 'module_number', 'title', 'subtitle', 'description', 'estimated_time'])
                ->with([
                    'topics:id,educational_module_id,topic_code,title,order_index,pdf_path',
                    'topics.video:id,module_topic_id',
                ])
                ->orderBy('module_number')
                ->get();

            foreach ($moduleModels as $module) {
                $topicItems = [];
                foreach ($module->topics as $topic) {
                    $topicItems[] = [
                        'code' => (string) $topic->topic_code,
                        'title' => $this->sanitizeCopy($topic->title),
                        'has_video' => $topic->hasPdf() && $topic->video !== null,
                        'has_pdf' => $topic->hasPdf(),
                    ];
                }

                $totalTopicsCount += count($topicItems);

                $modules[] = [
                    'id' => $module->id,
                    'number' => str_pad((string) $module->module_number, 2, '0', STR_PAD_LEFT),
                    'title' => $this->sanitizeCopy($module->title),
                    'subtitle' => $this->sanitizeCopy($module->subtitle),
                    'description' => $this->sanitizeCopy($module->description),
                    'duration' => $this->sanitizeCopy($module->estimated_time ?? '15 Menit'),
                    'topics' => $topicItems,
                ];
            }

            $hotlineModels = EmergencyHotline::query()
                ->select(['id', 'name', 'category', 'phone_number', 'address', 'operating_hours', 'description'])
                ->orderBy('id')
                ->get();

            foreach ($hotlineModels as $hotline) {
                $rawPhone = (string) ($hotline->phone_number ?? '');
                $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
                $isVerifiedPhone = $this->isVerifiedPhoneNumber($digits);

                $hotlines[] = [
                    'id' => $hotline->id,
                    'name' => $this->sanitizeCopy($hotline->name),
                    'category' => $this->sanitizeCopy($hotline->category),
                    'phone_display' => $isVerifiedPhone ? $this->sanitizeCopy($rawPhone) : null,
                    'tel_href' => $isVerifiedPhone ? 'tel:'.$digits : null,
                    'is_verified_phone' => $isVerifiedPhone,
                    'address' => $this->sanitizeCopy($hotline->address),
                    'operating_hours' => $this->sanitizeCopy($hotline->operating_hours),
                    'description' => $this->sanitizeCopy($hotline->description),
                ];
            }
        } catch (Throwable) {
            $dataLoadError = true;
        }

        $bloodSpectrum = [
            [
                'label' => 'Merah Terang',
                'status' => 'Fisiologis (Normal)',
                'tone' => 'normal',
                'swatch_hex' => '#B91C1C',
                'note' => 'Darah segar dengan aliran lancar saat peluruhan dinding rahim di hari ke-1 sampai ke-3 siklus haid.',
            ],
            [
                'label' => 'Cokelat Gelap / Kehitaman',
                'status' => 'Fisiologis (Oksidasi)',
                'tone' => 'normal',
                'swatch_hex' => '#5C2D06',
                'note' => 'Darah sisa pada awal atau akhir siklus yang teroksidasi alami karena keluar lebih perlahan.',
            ],
            [
                'label' => 'Merah Muda Pucat',
                'status' => 'Perlu Diamati',
                'tone' => 'caution',
                'swatch_hex' => '#F4A28C',
                'note' => 'Bercak awal (spotting) atau campuran cairan serviks; bila berulang di luar siklus, evaluasi kadar estrogen.',
            ],
            [
                'label' => 'Hitam Pekat, Gumpalan Besar, & Berbau',
                'status' => 'Rujuk Fasilitas Medis',
                'tone' => 'urgent',
                'swatch_hex' => '#291518',
                'note' => 'Bila gumpalan berdiameter lebih dari 2,5 cm disertai demam atau bau menyengat, periksakan segera ke dokter.',
            ],
        ];

        $figoVolumes = [
            [
                'category' => 'Hipomenore',
                'range' => '< 5 sampai 10 ml',
                'indicator' => 'Bercak singkat kurang dari 2 hari, pembalut jarang terisi.',
            ],
            [
                'category' => 'Eumenore (Normal)',
                'range' => '30 sampai 40 ml',
                'indicator' => 'Rentang fisiologis 5 sampai 80 ml per siklus (skor PBAC < 100), ganti pembalut 3 sampai 5 kali sehari.',
            ],
            [
                'category' => 'Menoragia (HMB)',
                'range' => '> 80 ml',
                'indicator' => 'Pembalut jenuh tiap 1 sampai 2 jam (skor PBAC >= 100), berisiko memicu anemia defisiensi besi.',
            ],
        ];

        return Inertia::render('Welcome', [
            'modules' => $modules,
            'totalTopicsCount' => $totalTopicsCount,
            'hotlines' => $hotlines,
            'bloodSpectrum' => $bloodSpectrum,
            'figoVolumes' => $figoVolumes,
            'dataLoadError' => $dataLoadError,
        ]);
    }

    private function isVerifiedPhoneNumber(string $digits): bool
    {
        if (strlen($digits) < 7) {
            return false;
        }

        // Seeded placeholder sequences such as 0812-7890-1234 must not render as live emergency tel links.
        $placeholderPatterns = ['78901234', '1234567', '67894321', '000000'];
        foreach ($placeholderPatterns as $pattern) {
            if (str_contains($digits, $pattern)) {
                return false;
            }
        }

        return true;
    }

    private function sanitizeCopy(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $cleaned = preg_replace('/\*([^*]+)\*/', '$1', $text) ?? $text;
        $cleaned = str_replace([' — ', '—', ' -- '], [', ', ', ', ', '], $cleaned);

        return trim($cleaned);
    }
}
