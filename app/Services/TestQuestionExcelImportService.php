<?php

namespace App\Services;

use App\Http\Requests\StoreTestQuestionRequest;
use App\Models\EducationalModule;
use App\Models\TestQuestion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use SimpleXMLElement;
use ZipArchive;

class TestQuestionExcelImportService
{
    /**
     * Mengimpor bank soal Pre-Test atau Post-Test dari berkas Excel (.xlsx).
     *
     * @return array{
     *     created: int,
     *     updated: int,
     *     skipped: int,
     *     total_rows: int,
     *     modules_affected: list<int>
     * }
     *
     * @throws ValidationException
     */
    public function import(
        string $filePath,
        string $questionType,
        bool $overwriteExisting = true,
        ?int $defaultModuleTarget = null,
    ): array {
        if (! in_array($questionType, [TestQuestion::TYPE_PRETEST, TestQuestion::TYPE_POSTTEST], true)) {
            throw new InvalidArgumentException("Jenis soal tidak valid: {$questionType}");
        }

        if (! file_exists($filePath)) {
            throw ValidationException::withMessages([
                'excel_file' => ['Berkas Excel (.xlsx) tidak ditemukan pada penyimpanan sementara server.'],
            ]);
        }

        $rows = $this->readTargetWorksheetRows($filePath);
        $headerInfo = $this->detectHeaderColumns($rows);

        if ($headerInfo === null) {
            throw ValidationException::withMessages([
                'excel_file' => ['Judul kolom tabel soal tidak ditemukan. Gunakan template resmi SIKERA yang memiliki kolom Teks Pertanyaan dan Pilihan A, Pilihan B, dst.'],
            ]);
        }

        $validModules = EducationalModule::query()
            ->orderBy('module_number')
            ->pluck('module_number')
            ->map(fn (mixed $number): int => (int) $number)
            ->all();

        $validatedRows = [];
        $rowErrors = [];

        foreach ($rows as $rowNumber => $row) {
            if ($rowNumber <= $headerInfo['header_row']) {
                continue;
            }

            if ($this->isRowEmpty($row, $headerInfo)) {
                continue;
            }

            $parsed = $this->parseAndValidateRow(
                rowNumber: $rowNumber,
                row: $row,
                headerInfo: $headerInfo,
                questionType: $questionType,
                validModules: $validModules,
                defaultModuleTarget: $defaultModuleTarget,
            );

            if ($parsed['error'] !== null) {
                $rowErrors[] = $parsed['error'];

                continue;
            }

            if ($parsed['data'] !== null) {
                $validatedRows[] = $parsed['data'];
            }
        }

        if ($rowErrors !== []) {
            $previewErrors = array_slice($rowErrors, 0, 5);
            $summary = implode(' ', $previewErrors);
            if (count($rowErrors) > 5) {
                $remaining = count($rowErrors) - 5;
                $summary .= " (dan {$remaining} kesalahan baris lainnya).";
            }

            throw ValidationException::withMessages([
                'excel_file' => [$summary],
            ]);
        }

        if ($validatedRows === []) {
            throw ValidationException::withMessages([
                'excel_file' => ['Berkas Excel belum memiliki baris soal yang terisi di bawah judul kolom.'],
            ]);
        }

        return $this->persistQuestions($validatedRows, $questionType, $overwriteExisting);
    }

    /**
     * @param  list<array{
     *     module_target: ?int,
     *     answer_format: string,
     *     question_text: string,
     *     options: list<array{label: string, text: string, points?: int}>,
     *     correct_answer: ?string,
     *     explanation: ?string
     * }>  $validatedRows
     * @return array{
     *     created: int,
     *     updated: int,
     *     skipped: int,
     *     total_rows: int,
     *     modules_affected: list<int>
     * }
     */
    private function persistQuestions(array $validatedRows, string $questionType, bool $overwriteExisting): array
    {
        $modulesAffected = [];
        if ($questionType === TestQuestion::TYPE_PRETEST) {
            $modulesAffected = array_values(array_unique(array_map(
                fn (array $row): int => (int) $row['module_target'],
                $validatedRows
            )));
            sort($modulesAffected);
        }

        return DB::transaction(function () use ($validatedRows, $questionType, $overwriteExisting, $modulesAffected): array {
            $existingQuery = TestQuestion::query()->where('question_type', $questionType);
            if ($questionType === TestQuestion::TYPE_PRETEST && $modulesAffected !== []) {
                $existingQuery->whereIn('module_target', $modulesAffected);
            }

            /** @var array<string, TestQuestion> $existingMap */
            $existingMap = [];
            foreach ($existingQuery->get() as $question) {
                $key = $this->questionLookupKey($question->module_target, $question->question_text);
                if (! isset($existingMap[$key])) {
                    $existingMap[$key] = $question;
                }
            }

            /** @var array<string, bool> $createdInBatch */
            $createdInBatch = [];
            $created = 0;
            $updated = 0;
            $skipped = 0;

            foreach ($validatedRows as $row) {
                $key = $this->questionLookupKey($row['module_target'], $row['question_text']);

                if (isset($existingMap[$key])) {
                    if ($overwriteExisting) {
                        $existingMap[$key]->update([
                            'answer_format' => $row['answer_format'],
                            'options' => $row['options'],
                            'correct_answer' => $row['correct_answer'],
                            'explanation' => $row['explanation'],
                        ]);

                        if (! isset($createdInBatch[$key])) {
                            $updated++;
                        }
                    } else {
                        $skipped++;
                    }

                    continue;
                }

                $newQuestion = TestQuestion::create([
                    'question_type' => $questionType,
                    'answer_format' => $row['answer_format'],
                    'module_target' => $row['module_target'],
                    'question_text' => $row['question_text'],
                    'options' => $row['options'],
                    'correct_answer' => $row['correct_answer'],
                    'explanation' => $row['explanation'],
                ]);

                $existingMap[$key] = $newQuestion;
                $createdInBatch[$key] = true;
                $created++;
            }

            return [
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'total_rows' => count($validatedRows),
                'modules_affected' => $modulesAffected,
            ];
        });
    }

    /**
     * @return array<int, array<int, string>>
     *
     * @throws ValidationException
     */
    private function readTargetWorksheetRows(string $filePath): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages([
                'excel_file' => ['Ekstensi PHP ZipArchive tidak tersedia pada server untuk membaca berkas Excel (.xlsx).'],
            ]);
        }

        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw ValidationException::withMessages([
                'excel_file' => ['Berkas Excel (.xlsx) tidak dapat dibaca. Pastikan berkas tidak rusak dan berformat .xlsx.'],
            ]);
        }

        try {
            $sharedStrings = $this->extractSharedStrings($zip);
            $sheets = $this->extractWorkbookSheets($zip);

            if ($sheets === []) {
                throw ValidationException::withMessages([
                    'excel_file' => ['Struktur lembar kerja Excel (.xlsx) tidak valid atau kosong.'],
                ]);
            }

            $selectedSheetPath = $this->pickTargetSheetPath($sheets);
            if ($selectedSheetPath === null) {
                throw ValidationException::withMessages([
                    'excel_file' => ['Lembar kerja daftar soal tidak ditemukan di dalam berkas Excel.'],
                ]);
            }

            $sheetXml = $zip->getFromName($selectedSheetPath);
            if (! is_string($sheetXml) || $sheetXml === '') {
                throw ValidationException::withMessages([
                    'excel_file' => ['Isi lembar kerja soal tidak dapat dibaca dari berkas Excel.'],
                ]);
            }

            return $this->parseSheetRows($sheetXml, $sharedStrings);
        } finally {
            $zip->close();
        }
    }

    /**
     * @return list<string>
     */
    private function extractSharedStrings(ZipArchive $zip): array
    {
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if (! is_string($sharedXml) || $sharedXml === '') {
            return [];
        }

        $xml = $this->loadXmlSafely($sharedXml);
        if (! $xml) {
            return [];
        }

        $strings = [];
        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
            } elseif (isset($si->r)) {
                $text = '';
                foreach ($si->r as $run) {
                    $text .= (string) $run->t;
                }
                $strings[] = $text;
            } else {
                $strings[] = '';
            }
        }

        return $strings;
    }

    /**
     * @return array<string, string>
     */
    private function extractWorkbookSheets(ZipArchive $zip): array
    {
        $workbookRaw = $zip->getFromName('xl/workbook.xml');
        $relsRaw = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if (! is_string($workbookRaw) || ! is_string($relsRaw)) {
            return [];
        }

        $workbookXml = $this->loadXmlSafely($workbookRaw);
        $relsXml = $this->loadXmlSafely($relsRaw);

        if (! $workbookXml || ! $relsXml || ! isset($workbookXml->sheets)) {
            return [];
        }

        $targets = [];
        foreach ($relsXml->Relationship as $rel) {
            $id = (string) $rel['Id'];
            $target = (string) $rel['Target'];
            if ($id !== '' && $target !== '') {
                $targets[$id] = $target;
            }
        }

        $sheets = [];
        foreach ($workbookXml->sheets->sheet as $sheet) {
            $name = (string) $sheet['name'];
            $relAttrs = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $rId = (string) ($relAttrs['id'] ?? $sheet['r:id'] ?? '');
            $target = $targets[$rId] ?? '';

            if ($name === '' || $target === '') {
                continue;
            }

            $normalizedTarget = ltrim($target, '/');
            if (! str_starts_with($normalizedTarget, 'xl/')) {
                $normalizedTarget = 'xl/'.$normalizedTarget;
            }

            $sheets[$name] = $normalizedTarget;
        }

        return $sheets;
    }

    /**
     * @param  array<string, string>  $sheets
     */
    private function pickTargetSheetPath(array $sheets): ?string
    {
        $candidates = [];
        foreach ($sheets as $name => $path) {
            $lower = mb_strtolower($name);
            if (
                str_contains($lower, 'petunjuk')
                || str_contains($lower, 'panduan')
                || str_contains($lower, 'ketentuan')
                || str_contains($lower, 'instruksi')
            ) {
                continue;
            }
            $candidates[$name] = $path;
        }

        if ($candidates === []) {
            $first = reset($sheets);

            return is_string($first) ? $first : null;
        }

        foreach ($candidates as $name => $path) {
            $lower = mb_strtolower($name);
            if (
                str_contains($lower, 'soal')
                || str_contains($lower, 'pre-test')
                || str_contains($lower, 'pretest')
                || str_contains($lower, 'post-test')
                || str_contains($lower, 'posttest')
                || str_contains($lower, 'kuesioner')
            ) {
                return $path;
            }
        }

        $firstCandidate = reset($candidates);

        return is_string($firstCandidate) ? $firstCandidate : null;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return array<int, array<int, string>>
     */
    private function parseSheetRows(string $xmlContent, array $sharedStrings): array
    {
        $xml = $this->loadXmlSafely($xmlContent);
        if (! $xml || ! isset($xml->sheetData)) {
            return [];
        }

        $rows = [];
        $fallbackRowNumber = 0;

        foreach ($xml->sheetData->row as $row) {
            $fallbackRowNumber++;
            $rowIdx = isset($row['r']) && is_numeric((string) $row['r'])
                ? (int) $row['r']
                : $fallbackRowNumber;

            $rowCells = [];
            $fallbackColIdx = 0;

            foreach ($row->c as $cell) {
                $cellRef = (string) $cell['r'];
                if (preg_match('/\A([A-Z]+)\d+\z/i', $cellRef, $matches) === 1) {
                    $colIdx = $this->colLetterToIndex($matches[1]);
                } else {
                    $colIdx = $fallbackColIdx;
                }
                $fallbackColIdx = $colIdx + 1;

                $type = (string) $cell['t'];
                if ($type === 's') {
                    $sharedIdx = (int) $cell->v;
                    $value = $sharedStrings[$sharedIdx] ?? '';
                } elseif ($type === 'inlineStr') {
                    if (isset($cell->is->t)) {
                        $value = (string) $cell->is->t;
                    } elseif (isset($cell->is->r)) {
                        $text = '';
                        foreach ($cell->is->r as $run) {
                            $text .= (string) $run->t;
                        }
                        $value = $text;
                    } else {
                        $value = '';
                    }
                } else {
                    $value = (string) $cell->v;
                }

                $rowCells[$colIdx] = $value;
            }

            $rows[$rowIdx] = $rowCells;
        }

        ksort($rows);

        return $rows;
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @return array{
     *     header_row: int,
     *     module_target: ?int,
     *     answer_format: ?int,
     *     question_text: int,
     *     option_columns: array<string, int>,
     *     point_columns: array<string, int>,
     *     correct_answer: ?int,
     *     likert_points: ?int,
     *     explanation: ?int
     * }|null
     */
    private function detectHeaderColumns(array $rows): ?array
    {
        foreach ($rows as $rowNumber => $row) {
            $moduleTargetCol = null;
            $answerFormatCol = null;
            $questionTextCol = null;
            $optionColumns = [];
            $pointColumns = [];
            $correctAnswerCol = null;
            $likertPointsCol = null;
            $explanationCol = null;

            foreach ($row as $colIdx => $rawValue) {
                $header = $this->normalizeHeader($rawValue);
                if ($header === '') {
                    continue;
                }

                if (in_array($header, ['NOMOR MODUL TARGET', 'NOMOR MODUL', 'MODUL TARGET', 'MODUL SASARAN', 'MODUL'], true)) {
                    $moduleTargetCol = $colIdx;
                } elseif (in_array($header, ['BENTUK SOAL', 'FORMAT SOAL', 'BENTUK INSTRUMEN', 'JENIS SOAL', 'TIPE SOAL'], true)) {
                    $answerFormatCol = $colIdx;
                } elseif (in_array($header, ['TEKS PERTANYAAN', 'PERTANYAAN', 'TEKS PERTANYAAN KUESIONER', 'BUTIR SOAL'], true)) {
                    $questionTextCol = $colIdx;
                } elseif (preg_match('/\A(?:PILIHAN(?:\s+JAWABAN)?|OPSI)\s+([A-Z])\z/', $header, $match) === 1) {
                    $optionColumns[$match[1]] = $colIdx;
                } elseif (preg_match('/\A(?:POIN|BOBOT(?:\s+POIN)?)\s+(?:PILIHAN\s+|OPSI\s+)?([A-Z])\z/', $header, $match) === 1) {
                    $pointColumns[$match[1]] = $colIdx;
                } elseif (in_array($header, ['KUNCI JAWABAN', 'KUNCI'], true)) {
                    $correctAnswerCol = $colIdx;
                } elseif (in_array($header, ['BOBOT POIN LIKERT', 'BOBOT POIN', 'POIN LIKERT', 'SKOR LIKERT'], true)) {
                    $likertPointsCol = $colIdx;
                } elseif (in_array($header, ['PEMBAHASAN ILMIAH', 'PEMBAHASAN', 'PENJELASAN ILMIAH', 'PENJELASAN'], true)) {
                    $explanationCol = $colIdx;
                }
            }

            if ($questionTextCol !== null && count($optionColumns) >= 2) {
                ksort($optionColumns);
                ksort($pointColumns);

                return [
                    'header_row' => $rowNumber,
                    'module_target' => $moduleTargetCol,
                    'answer_format' => $answerFormatCol,
                    'question_text' => $questionTextCol,
                    'option_columns' => $optionColumns,
                    'point_columns' => $pointColumns,
                    'correct_answer' => $correctAnswerCol,
                    'likert_points' => $likertPointsCol,
                    'explanation' => $explanationCol,
                ];
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $row
     * @param  array{
     *     header_row: int,
     *     module_target: ?int,
     *     answer_format: ?int,
     *     question_text: int,
     *     option_columns: array<string, int>,
     *     point_columns: array<string, int>,
     *     correct_answer: ?int,
     *     likert_points: ?int,
     *     explanation: ?int
     * }  $headerInfo
     */
    private function isRowEmpty(array $row, array $headerInfo): bool
    {
        if (trim($row[$headerInfo['question_text']] ?? '') !== '') {
            return false;
        }

        foreach ($headerInfo['option_columns'] as $colIdx) {
            if (trim($row[$colIdx] ?? '') !== '') {
                return false;
            }
        }

        if ($headerInfo['correct_answer'] !== null && trim($row[$headerInfo['correct_answer']] ?? '') !== '') {
            return false;
        }

        if ($headerInfo['likert_points'] !== null && trim($row[$headerInfo['likert_points']] ?? '') !== '') {
            return false;
        }

        return true;
    }

    /**
     * @param  array<int, string>  $row
     * @param  array{
     *     header_row: int,
     *     module_target: ?int,
     *     answer_format: ?int,
     *     question_text: int,
     *     option_columns: array<string, int>,
     *     point_columns: array<string, int>,
     *     correct_answer: ?int,
     *     likert_points: ?int,
     *     explanation: ?int
     * }  $headerInfo
     * @param  list<int>  $validModules
     * @return array{
     *     data: ?array{
     *         module_target: ?int,
     *         answer_format: string,
     *         question_text: string,
     *         options: list<array{label: string, text: string, points?: int}>,
     *         correct_answer: ?string,
     *         explanation: ?string
     *     },
     *     error: ?string
     * }
     */
    private function parseAndValidateRow(
        int $rowNumber,
        array $row,
        array $headerInfo,
        string $questionType,
        array $validModules,
        ?int $defaultModuleTarget,
    ): array {
        $rawQuestionText = trim($row[$headerInfo['question_text']] ?? '');
        $rawCorrectAnswer = $headerInfo['correct_answer'] !== null ? trim($row[$headerInfo['correct_answer']] ?? '') : '';
        $rawLikertPoints = $headerInfo['likert_points'] !== null ? trim($row[$headerInfo['likert_points']] ?? '') : '';
        $rawFormat = $headerInfo['answer_format'] !== null ? trim($row[$headerInfo['answer_format']] ?? '') : '';
        $rawExplanation = $headerInfo['explanation'] !== null ? trim($row[$headerInfo['explanation']] ?? '') : '';

        $formatResult = $this->resolveAnswerFormat($rawFormat, $rawCorrectAnswer, $rawLikertPoints, $rowNumber);
        if ($formatResult['error'] !== null) {
            return ['data' => null, 'error' => $formatResult['error']];
        }
        $answerFormat = $formatResult['format'];

        $moduleTarget = null;
        if ($questionType === TestQuestion::TYPE_PRETEST) {
            $moduleResult = $this->resolvePretestModuleTarget($row, $headerInfo['module_target'], $validModules, $defaultModuleTarget, $rowNumber);
            if ($moduleResult['error'] !== null) {
                return ['data' => null, 'error' => $moduleResult['error']];
            }
            $moduleTarget = $moduleResult['module_target'];
        }

        $options = [];
        foreach ($headerInfo['option_columns'] as $label => $colIdx) {
            $text = trim($row[$colIdx] ?? '');
            if ($text !== '') {
                $options[] = [
                    'label' => $label,
                    'text' => $text,
                ];
            }
        }

        $correctAnswer = null;
        if ($answerFormat === TestQuestion::FORMAT_LIKERT) {
            $pointsResult = $this->attachLikertPoints($options, $rawLikertPoints, $row, $headerInfo['point_columns'], $rowNumber);
            if ($pointsResult['error'] !== null) {
                return ['data' => null, 'error' => $pointsResult['error']];
            }
            $options = $pointsResult['options'];
        } else {
            $normalizedKey = strtoupper($rawCorrectAnswer);
            $correctAnswer = ($normalizedKey === '' || $normalizedKey === '-') ? '' : $normalizedKey;
        }

        $payload = [
            'answer_format' => $answerFormat,
            'question_text' => $rawQuestionText,
            'options' => $options,
            'correct_answer' => $correctAnswer,
            'explanation' => $rawExplanation === '' ? null : $rawExplanation,
        ];

        $validator = Validator::make(
            $payload,
            StoreTestQuestionRequest::rulesForFormat($answerFormat),
            [
                ...StoreTestQuestionRequest::defaultMessages(),
                'question_text.required' => 'Teks pertanyaan wajib diisi.',
                'question_text.max' => 'Teks pertanyaan maksimal 2000 karakter.',
                'explanation.max' => 'Pembahasan ilmiah maksimal 2000 karakter.',
            ]
        );

        $validator->after(function (\Illuminate\Validation\Validator $validator) use ($payload): void {
            StoreTestQuestionRequest::validateLikertPoints($validator, $payload);
        });

        if ($validator->fails()) {
            return [
                'data' => null,
                'error' => "Baris {$rowNumber}: ".$validator->errors()->first(),
            ];
        }

        return [
            'data' => [
                'module_target' => $moduleTarget,
                'answer_format' => $answerFormat,
                'question_text' => $rawQuestionText,
                'options' => $options,
                'correct_answer' => $answerFormat === TestQuestion::FORMAT_LIKERT ? null : $correctAnswer,
                'explanation' => $rawExplanation === '' ? null : $rawExplanation,
            ],
            'error' => null,
        ];
    }

    /**
     * @return array{format: string, error: ?string}
     */
    private function resolveAnswerFormat(
        string $rawFormat,
        string $rawCorrectAnswer,
        string $rawLikertPoints,
        int $rowNumber,
    ): array {
        if ($rawFormat === '') {
            if ($rawLikertPoints !== '' && ($rawCorrectAnswer === '' || $rawCorrectAnswer === '-')) {
                return ['format' => TestQuestion::FORMAT_LIKERT, 'error' => null];
            }

            return ['format' => TestQuestion::FORMAT_MULTIPLE_CHOICE, 'error' => null];
        }

        $normalized = mb_strtolower((string) preg_replace('/\s+/', ' ', $rawFormat));
        if (in_array($normalized, ['pilihan ganda', 'pilihan_ganda', 'multiple_choice', 'multiple choice', 'pg'], true)) {
            return ['format' => TestQuestion::FORMAT_MULTIPLE_CHOICE, 'error' => null];
        }

        if (in_array($normalized, ['skala likert', 'skala_likert', 'likert'], true)) {
            return ['format' => TestQuestion::FORMAT_LIKERT, 'error' => null];
        }

        return [
            'format' => TestQuestion::FORMAT_MULTIPLE_CHOICE,
            'error' => "Baris {$rowNumber}: Bentuk soal \"{$rawFormat}\" tidak dikenali. Isi dengan \"Pilihan Ganda\" atau \"Skala Likert\".",
        ];
    }

    /**
     * @param  array<int, string>  $row
     * @param  list<int>  $validModules
     * @return array{module_target: ?int, error: ?string}
     */
    private function resolvePretestModuleTarget(
        array $row,
        ?int $moduleColIdx,
        array $validModules,
        ?int $defaultModuleTarget,
        int $rowNumber,
    ): array {
        if ($validModules === []) {
            return [
                'module_target' => null,
                'error' => "Baris {$rowNumber}: Belum ada modul edukasi yang terdaftar di Kelola Modul.",
            ];
        }

        $rawModule = $moduleColIdx !== null ? trim($row[$moduleColIdx] ?? '') : '';

        if ($rawModule === '') {
            if ($defaultModuleTarget !== null && in_array($defaultModuleTarget, $validModules, true)) {
                return ['module_target' => $defaultModuleTarget, 'error' => null];
            }

            return [
                'module_target' => null,
                'error' => "Baris {$rowNumber}: Kolom Nomor Modul Target wajib diisi untuk soal Pre-Test.",
            ];
        }

        if (preg_match('/\A\d+(?:\.0+)?\z/', $rawModule) !== 1) {
            return [
                'module_target' => null,
                'error' => "Baris {$rowNumber}: Nomor Modul Target \"{$rawModule}\" harus berupa angka bulat.",
            ];
        }

        $moduleNumber = (int) $rawModule;
        if (! in_array($moduleNumber, $validModules, true)) {
            $availableList = implode(', ', $validModules);

            return [
                'module_target' => null,
                'error' => "Baris {$rowNumber}: Modul {$moduleNumber} belum terdaftar di Kelola Modul. Nomor modul yang tersedia: {$availableList}.",
            ];
        }

        return ['module_target' => $moduleNumber, 'error' => null];
    }

    /**
     * @param  list<array{label: string, text: string}>  $options
     * @param  array<int, string>  $row
     * @param  array<string, int>  $pointColumns
     * @return array{options: list<array{label: string, text: string, points?: int}>, error: ?string}
     */
    private function attachLikertPoints(
        array $options,
        string $rawLikertPoints,
        array $row,
        array $pointColumns,
        int $rowNumber,
    ): array {
        if (count($options) < 2) {
            return [
                'options' => $options,
                'error' => "Baris {$rowNumber}: Tambahkan minimal dua pilihan jawaban.",
            ];
        }

        if ($rawLikertPoints !== '') {
            $tokens = array_values(array_filter(
                array_map('trim', (array) preg_split('/[,;|]+/', $rawLikertPoints)),
                fn (string $token): bool => $token !== ''
            ));

            if (str_contains($rawLikertPoints, '=') || str_contains($rawLikertPoints, ':')) {
                $mappedPoints = [];
                $filledLabels = array_column($options, 'label');

                foreach ($tokens as $token) {
                    if (preg_match('/\A([A-Za-z])\s*[=:]\s*(-?\d+)\z/', $token, $match) !== 1) {
                        return [
                            'options' => $options,
                            'error' => "Baris {$rowNumber}: Format Bobot Poin Likert \"{$token}\" tidak valid. Gunakan angka bulat 0 sampai 5 seperti \"0, 1, 2, 3, 4, 5\" atau \"A=0, B=1\".",
                        ];
                    }

                    $label = strtoupper($match[1]);
                    if (! in_array($label, $filledLabels, true)) {
                        return [
                            'options' => $options,
                            'error' => "Baris {$rowNumber}: Label poin \"{$label}\" tidak memiliki teks pilihan jawaban yang terisi.",
                        ];
                    }

                    $mappedPoints[$label] = (int) $match[2];
                }

                $withPoints = [];
                foreach ($options as $option) {
                    if (! array_key_exists($option['label'], $mappedPoints)) {
                        return [
                            'options' => $options,
                            'error' => "Baris {$rowNumber}: Pilihan {$option['label']} belum memiliki bobot poin Likert.",
                        ];
                    }

                    $withPoints[] = [
                        'label' => $option['label'],
                        'text' => $option['text'],
                        'points' => $mappedPoints[$option['label']],
                    ];
                }

                return ['options' => $withPoints, 'error' => null];
            }

            if (count($tokens) !== count($options)) {
                $tokenCount = count($tokens);
                $optionCount = count($options);

                return [
                    'options' => $options,
                    'error' => "Baris {$rowNumber}: Jumlah nilai Bobot Poin Likert ({$tokenCount}) harus sama dengan jumlah pilihan jawaban yang diisi ({$optionCount}).",
                ];
            }

            $withPoints = [];
            foreach ($options as $index => $option) {
                $token = $tokens[$index];
                if (preg_match('/\A-?\d+\z/', $token) !== 1) {
                    return [
                        'options' => $options,
                        'error' => "Baris {$rowNumber}: Bobot poin Likert harus berupa angka bulat 0 sampai 5.",
                    ];
                }

                $withPoints[] = [
                    'label' => $option['label'],
                    'text' => $option['text'],
                    'points' => (int) $token,
                ];
            }

            return ['options' => $withPoints, 'error' => null];
        }

        if ($pointColumns !== []) {
            $withPoints = [];
            foreach ($options as $option) {
                $colIdx = $pointColumns[$option['label']] ?? null;
                $rawCell = $colIdx !== null ? trim($row[$colIdx] ?? '') : '';
                if ($rawCell === '' || preg_match('/\A-?\d+(?:\.0+)?\z/', $rawCell) !== 1) {
                    return [
                        'options' => $options,
                        'error' => "Baris {$rowNumber}: Bobot poin untuk Pilihan {$option['label']} harus berupa angka bulat 0 sampai 5.",
                    ];
                }

                $withPoints[] = [
                    'label' => $option['label'],
                    'text' => $option['text'],
                    'points' => (int) $rawCell,
                ];
            }

            return ['options' => $withPoints, 'error' => null];
        }

        return [
            'options' => $options,
            'error' => "Baris {$rowNumber}: Soal Skala Likert wajib mengisi kolom Bobot Poin Likert (angka bulat 0 sampai 5 sesuai jumlah pilihan).",
        ];
    }

    private function normalizeHeader(string $header): string
    {
        $withoutParens = (string) preg_replace('/\([^)]*\)/', '', $header);
        $withoutStars = str_replace('*', '', $withoutParens);
        $collapsed = (string) preg_replace('/\s+/', ' ', trim($withoutStars));

        return strtoupper($collapsed);
    }

    private function questionLookupKey(?int $moduleTarget, string $questionText): string
    {
        $prefix = $moduleTarget !== null ? (string) $moduleTarget : 'post';

        return $prefix.'::'.mb_strtolower(trim($questionText));
    }

    private function loadXmlSafely(string $rawXml): ?SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($rawXml, SimpleXMLElement::class, LIBXML_NONET);

            return $xml instanceof SimpleXMLElement ? $xml : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function colLetterToIndex(string $col): int
    {
        $col = strtoupper($col);
        $idx = 0;
        for ($i = 0; $i < strlen($col); $i++) {
            $idx = $idx * 26 + (ord($col[$i]) - ord('A') + 1);
        }

        return $idx - 1;
    }
}
