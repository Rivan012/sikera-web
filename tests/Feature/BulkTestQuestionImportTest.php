<?php

namespace Tests\Feature;

use App\Models\TestQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use ZipArchive;

class BulkTestQuestionImportTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $mahasiswa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('role', 'admin')->firstOrFail();
        $this->mahasiswa = User::create([
            'name' => 'Sinta Impor',
            'initials' => 'SI',
            'email' => 'sinta.impor@unib.ac.id',
            'nim' => 'G1A026333',
            'role' => 'mahasiswa',
            'gender' => 'P',
            'usia' => 19,
            'agama' => 'Islam',
            'prodi' => 'Informatika',
            'fakultas' => 'Fakultas Teknik (FT)',
            'pendidikan_terakhir' => 'SMA/SMK/MA/Sederajat',
            'is_biodata_filled' => true,
            'pretest_completed' => false,
            'posttest_completed' => false,
            'password' => Hash::make('password'),
        ]);
    }

    public function test_admin_dapat_mengunduh_template_pretest_dan_posttest_sedangkan_mahasiswa_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.pretest-questions.template'))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=Format_Soal_Pretest_SIKERA.xlsx');

        $this->actingAs($this->admin)
            ->get(route('admin.posttest-questions.template'))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=Format_Soal_Posttest_SIKERA.xlsx');

        $this->actingAs($this->mahasiswa)
            ->get(route('admin.pretest-questions.template'))
            ->assertForbidden();

        $this->actingAs($this->mahasiswa)
            ->get(route('admin.posttest-questions.template'))
            ->assertForbidden();
    }

    public function test_admin_dapat_mengunggah_template_pretest_resmi_dengan_ekstensi_tmp(): void
    {
        TestQuestion::preTest()->delete();

        $tempPath = tempnam(sys_get_temp_dir(), 'sikera-pre-').'.tmp';
        copy(public_path('templates/format_soal_pretest_sikera.xlsx'), $tempPath);

        try {
            $upload = new UploadedFile(
                $tempPath,
                'Format_Soal_Pretest_SIKERA.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $this->actingAs($this->admin)
                ->post(route('admin.pretest-questions.import'), [
                    'excel_file' => $upload,
                    'overwrite' => 'true',
                    'default_module_target' => 1,
                ])
                ->assertRedirect(route('admin.pretest-questions.index', ['module' => 1]))
                ->assertSessionHas('success');

            $this->assertSame(4, TestQuestion::preTest()->count());

            $mcMod1 = TestQuestion::preTest()
                ->where('module_target', 1)
                ->where('answer_format', TestQuestion::FORMAT_MULTIPLE_CHOICE)
                ->sole();
            $this->assertSame('B', $mcMod1->correct_answer);
            $this->assertCount(4, $mcMod1->options);

            $likertMod1 = TestQuestion::preTest()
                ->where('module_target', 1)
                ->where('answer_format', TestQuestion::FORMAT_LIKERT)
                ->sole();
            $this->assertNull($likertMod1->correct_answer);
            $this->assertCount(6, $likertMod1->options);
            $this->assertSame(0, $likertMod1->options[0]['points']);
            $this->assertSame(5, $likertMod1->options[5]['points']);

            $likertMod3 = TestQuestion::preTest()
                ->where('module_target', 3)
                ->where('answer_format', TestQuestion::FORMAT_LIKERT)
                ->sole();
            $this->assertSame(1, $likertMod3->options[0]['points']);
            $this->assertSame(5, $likertMod3->options[4]['points']);
        } finally {
            @unlink($tempPath);
        }
    }

    public function test_admin_dapat_mengunggah_template_posttest_resmi(): void
    {
        TestQuestion::postTest()->delete();

        $upload = new UploadedFile(
            public_path('templates/format_soal_posttest_sikera.xlsx'),
            'Format_Soal_Posttest_SIKERA.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $this->actingAs($this->admin)
            ->post(route('admin.posttest-questions.import'), [
                'excel_file' => $upload,
                'overwrite' => '1',
            ])
            ->assertRedirect(route('admin.posttest-questions.index'))
            ->assertSessionHas('success');

        $postQuestions = TestQuestion::postTest()->orderBy('id')->get();
        $this->assertCount(4, $postQuestions);
        foreach ($postQuestions as $question) {
            $this->assertNull($question->module_target);
        }

        $fiveOptionMc = $postQuestions->firstWhere('correct_answer', 'E');
        $this->assertNotNull($fiveOptionMc);
        $this->assertCount(5, $fiveOptionMc->options);
        $this->assertSame(TestQuestion::FORMAT_MULTIPLE_CHOICE, $fiveOptionMc->answer_format);

        $likertSix = $postQuestions->first(fn (TestQuestion $q): bool => $q->isLikert() && count($q->options) === 6);
        $this->assertNotNull($likertSix);
        $this->assertNull($likertSix->correct_answer);
        $this->assertSame(5, $likertSix->maxPoints());
    }

    public function test_bulk_upload_mendukung_opsi_hingga_g_format_berlabel_dan_upsert_menjaga_id(): void
    {
        $existing = TestQuestion::create([
            'question_type' => TestQuestion::TYPE_PRETEST,
            'answer_format' => TestQuestion::FORMAT_MULTIPLE_CHOICE,
            'module_target' => 2,
            'question_text' => 'Pertanyaan yang akan diperbarui tanpa ganti ID',
            'options' => [
                ['label' => 'A', 'text' => 'Lama A'],
                ['label' => 'B', 'text' => 'Lama B'],
            ],
            'correct_answer' => 'A',
            'explanation' => 'Penjelasan lama',
        ]);

        $xlsxPath = $this->createXlsxWorkbook('1. Bank Soal Pre-Test', [
            [
                'Nomor Modul Target*',
                'Bentuk Soal*',
                'Teks Pertanyaan*',
                'Pilihan A*',
                'Pilihan B*',
                'Pilihan C',
                'Pilihan D',
                'Pilihan E',
                'Pilihan F',
                'Pilihan G',
                'Kunci Jawaban (Khusus PG)',
                'Bobot Poin Likert (0-5)',
                'Pembahasan Ilmiah (Opsional)',
            ],
            [
                '2',
                'Pilihan Ganda',
                'Pertanyaan yang akan diperbarui tanpa ganti ID',
                'Opsi A',
                'Opsi B',
                'Opsi C',
                'Opsi D',
                'Opsi E',
                'Opsi F',
                'Opsi G Benar',
                'G',
                '',
                'Penjelasan baru setelah upsert',
            ],
            [
                '4',
                'Skala Likert',
                'Soal Likert format berlabel Modul 4',
                'Tidak Siap',
                'Cukup Siap',
                'Sangat Siap',
                '',
                '',
                '',
                '',
                '',
                'A=0, B=2, C=5',
                'Pembahasan Likert berlabel',
            ],
        ]);

        try {
            $this->actingAs($this->admin)
                ->post(route('admin.pretest-questions.import'), [
                    'excel_file' => new UploadedFile($xlsxPath, 'custom_pretest.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                    'overwrite' => 'true',
                ])
                ->assertRedirect(route('admin.pretest-questions.index', ['module' => 2]))
                ->assertSessionHas('success');

            $existing->refresh();
            $this->assertSame('G', $existing->correct_answer);
            $this->assertCount(7, $existing->options);
            $this->assertSame('Opsi G Benar', $existing->options[6]['text']);
            $this->assertSame('Penjelasan baru setelah upsert', $existing->explanation);

            $likertMod4 = TestQuestion::preTest()
                ->where('module_target', 4)
                ->where('question_text', 'Soal Likert format berlabel Modul 4')
                ->sole();
            $this->assertSame(TestQuestion::FORMAT_LIKERT, $likertMod4->answer_format);
            $this->assertSame(0, $likertMod4->options[0]['points']);
            $this->assertSame(2, $likertMod4->options[1]['points']);
            $this->assertSame(5, $likertMod4->options[2]['points']);

            // Uji overwrite = false melewati soal yang sudah ada dan hanya menambah soal baru
            $skipXlsxPath = $this->createXlsxWorkbook('1. Bank Soal Pre-Test', [
                ['Nomor Modul Target*', 'Bentuk Soal*', 'Teks Pertanyaan*', 'Pilihan A*', 'Pilihan B*', 'Kunci Jawaban (Khusus PG)'],
                ['2', 'Pilihan Ganda', 'Pertanyaan yang akan diperbarui tanpa ganti ID', 'Coba Timpa A', 'Coba Timpa B', 'A'],
                ['2', 'Pilihan Ganda', 'Soal baru tambahan saat skip duplikat', 'Benar', 'Salah', 'A'],
            ]);

            try {
                $this->actingAs($this->admin)
                    ->post(route('admin.pretest-questions.import'), [
                        'excel_file' => new UploadedFile($skipXlsxPath, 'skip_dup.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                        'overwrite' => 'false',
                    ])
                    ->assertRedirect(route('admin.pretest-questions.index', ['module' => 2]))
                    ->assertSessionHas('success');

                $existing->refresh();
                $this->assertSame('G', $existing->correct_answer);
                $this->assertDatabaseHas('test_questions', [
                    'question_type' => TestQuestion::TYPE_PRETEST,
                    'module_target' => 2,
                    'question_text' => 'Soal baru tambahan saat skip duplikat',
                ]);
            } finally {
                @unlink($skipXlsxPath);
            }
        } finally {
            @unlink($xlsxPath);
        }
    }

    public function test_bulk_upload_menolak_baris_tidak_valid_dan_melakukan_rollback_atomik(): void
    {
        $initialCount = TestQuestion::count();

        $cases = [
            'modul tidak terdaftar' => [
                'route' => 'admin.pretest-questions.import',
                'headers' => ['Nomor Modul Target*', 'Bentuk Soal*', 'Teks Pertanyaan*', 'Pilihan A*', 'Pilihan B*', 'Kunci Jawaban (Khusus PG)'],
                'rows' => [
                    ['1', 'Pilihan Ganda', 'Baris valid yang harus di-rollback', 'Opsi A', 'Opsi B', 'A'],
                    ['99', 'Pilihan Ganda', 'Baris modul tidak ada', 'Opsi A', 'Opsi B', 'A'],
                ],
                'expectedSubstring' => 'Baris 3: Modul 99 belum terdaftar',
            ],
            'kunci di luar opsi' => [
                'route' => 'admin.posttest-questions.import',
                'headers' => ['Bentuk Soal*', 'Teks Pertanyaan*', 'Pilihan A*', 'Pilihan B*', 'Kunci Jawaban (Khusus PG)'],
                'rows' => [
                    ['Pilihan Ganda', 'Baris valid posttest', 'Ya', 'Tidak', 'A'],
                    ['Pilihan Ganda', 'Kunci di luar pilihan', 'Ya', 'Tidak', 'D'],
                ],
                'expectedSubstring' => 'Baris 3:',
            ],
            'poin likert melebihi 5' => [
                'route' => 'admin.posttest-questions.import',
                'headers' => ['Bentuk Soal*', 'Teks Pertanyaan*', 'Pilihan A*', 'Pilihan B*', 'Bobot Poin Likert (0-5)'],
                'rows' => [
                    ['Skala Likert', 'Likert valid', 'Rendah', 'Tinggi', '1, 5'],
                    ['Skala Likert', 'Likert poin 6', 'Rendah', 'Tinggi', '0, 6'],
                ],
                'expectedSubstring' => 'Baris 3:',
            ],
            'poin likert semua nol' => [
                'route' => 'admin.posttest-questions.import',
                'headers' => ['Bentuk Soal*', 'Teks Pertanyaan*', 'Pilihan A*', 'Pilihan B*', 'Bobot Poin Likert (0-5)'],
                'rows' => [
                    ['Skala Likert', 'Likert semua nol', 'Nol A', 'Nol B', '0, 0'],
                ],
                'expectedSubstring' => 'Baris 2:',
            ],
            'jumlah poin tidak cocok' => [
                'route' => 'admin.posttest-questions.import',
                'headers' => ['Bentuk Soal*', 'Teks Pertanyaan*', 'Pilihan A*', 'Pilihan B*', 'Pilihan C', 'Bobot Poin Likert (0-5)'],
                'rows' => [
                    ['Skala Likert', 'Jumlah poin kurang', 'A', 'B', 'C', '1, 2'],
                ],
                'expectedSubstring' => 'Baris 2: Jumlah nilai Bobot Poin Likert (2)',
            ],
        ];

        foreach ($cases as $label => $case) {
            $path = $this->createXlsxWorkbook('1. Bank Soal', [$case['headers'], ...$case['rows']]);

            try {
                $response = $this->actingAs($this->admin)
                    ->post(route($case['route']), [
                        'excel_file' => new UploadedFile($path, 'invalid.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                    ]);

                $response->assertSessionHasErrors('excel_file');
                $errorMessage = (string) session('errors')->first('excel_file');
                $this->assertStringContainsString($case['expectedSubstring'], $errorMessage, "Kasus {$label} tidak mengembalikan pesan baris yang diharapkan.");
                $this->assertSame($initialCount, TestQuestion::count(), "Kasus {$label} seharusnya melakukan rollback atomik.");
            } finally {
                @unlink($path);
            }
        }

        // Non-xlsx file rejected
        $fakePdf = UploadedFile::fake()->create('soal.pdf', 50, 'application/pdf');
        $this->actingAs($this->admin)
            ->post(route('admin.pretest-questions.import'), ['excel_file' => $fakePdf])
            ->assertSessionHasErrors('excel_file');
    }

    public function test_api_v1_template_dan_bulk_import_soal_khusus_admin(): void
    {
        $adminToken = $this->admin->createToken('admin-bulk')->plainTextToken;
        $mhsToken = $this->mahasiswa->createToken('mhs-bulk')->plainTextToken;

        $this->withToken($mhsToken)
            ->get('/api/v1/admin/pretest-questions/template')
            ->assertForbidden();

        $this->withToken($mhsToken)
            ->postJson('/api/v1/admin/posttest-questions/import', [
                'excel_file' => new UploadedFile(
                    public_path('templates/format_soal_posttest_sikera.xlsx'),
                    'posttest.xlsx',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    null,
                    true
                ),
            ])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();

        $this->withToken($adminToken)
            ->get('/api/v1/admin/pretest-questions/template')
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=Format_Soal_Pretest_SIKERA.xlsx');

        $this->withToken($adminToken)
            ->get('/api/v1/admin/posttest-questions/template')
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=Format_Soal_Posttest_SIKERA.xlsx');

        TestQuestion::postTest()->delete();

        $this->withToken($adminToken)
            ->postJson('/api/v1/admin/posttest-questions/import', [
                'excel_file' => new UploadedFile(
                    public_path('templates/format_soal_posttest_sikera.xlsx'),
                    'posttest.xlsx',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    null,
                    true
                ),
                'overwrite' => 'true',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.created', 4);

        // Uji respons 422 JSON saat isi Excel tidak valid
        $badPath = $this->createXlsxWorkbook('1. Bank Soal Post-Test', [
            ['Bentuk Soal*', 'Teks Pertanyaan*', 'Pilihan A*', 'Pilihan B*', 'Kunci Jawaban (Khusus PG)'],
            ['Pilihan Ganda', 'Kunci salah via API', 'Opsi A', 'Opsi B', 'Z'],
        ]);

        try {
            $this->withToken($adminToken)
                ->postJson('/api/v1/admin/posttest-questions/import', [
                    'excel_file' => new UploadedFile($badPath, 'bad.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('excel_file');
        } finally {
            @unlink($badPath);
        }
    }

    /**
     * Membuat berkas .xlsx minimal yang valid menggunakan ZipArchive bawaan PHP.
     *
     * @param  list<list<string>>  $rows
     */
    private function createXlsxWorkbook(string $sheetName, array $rows): string
    {
        $tempBase = tempnam(sys_get_temp_dir(), 'sikera-xlsx-');
        $xlsxPath = $tempBase.'.xlsx';
        rename($tempBase, $xlsxPath);

        $rowsXml = '';
        foreach ($rows as $rowIndex => $cells) {
            $excelRow = $rowIndex + 1;
            $cellsXml = '';
            foreach ($cells as $colIndex => $value) {
                $colLetter = $this->indexToColLetter($colIndex);
                $escaped = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cellsXml .= "<c r=\"{$colLetter}{$excelRow}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>";
            }
            $rowsXml .= "<row r=\"{$excelRow}\">{$cellsXml}</row>";
        }

        $safeSheetName = htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            ."<sheets><sheet name=\"{$safeSheetName}\" sheetId=\"1\" r:id=\"rId1\"/></sheets>"
            .'</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            ."<sheetData>{$rowsXml}</sheetData>"
            .'</worksheet>');
        $zip->close();

        return $xlsxPath;
    }

    private function indexToColLetter(int $index): string
    {
        $letter = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $num = intdiv($num - 1, 26);
        }

        return $letter;
    }
}
