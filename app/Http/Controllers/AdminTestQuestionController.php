<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportTestQuestionsRequest;
use App\Http\Requests\StorePosttestQuestionRequest;
use App\Http\Requests\StorePretestQuestionRequest;
use App\Models\TestQuestion;
use App\Services\TestQuestionExcelImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class AdminTestQuestionController extends Controller
{
    private function authorizeAdmin(): void
    {
        if (! Auth::check() || ! Auth::user()->isAdmin()) {
            abort(403, 'Anda tidak memiliki hak akses ke halaman pengelolaan soal evaluasi.');
        }
    }

    public function indexPretest(Request $request): Response
    {
        $this->authorizeAdmin();

        $searchQuery = trim((string) $request->query('q', ''));

        $questions = TestQuestion::preTest()
            ->when($searchQuery !== '', function ($query) use ($searchQuery): void {
                $query->where('question_text', 'like', "%{$searchQuery}%");
            })
            ->orderBy('id')
            ->get()
            ->map(fn (TestQuestion $q): array => [
                'id' => $q->id,
                'answer_format' => $q->answer_format ?? TestQuestion::FORMAT_MULTIPLE_CHOICE,
                'question_text' => $q->question_text,
                'options' => $q->options,
                'correct_answer' => $q->correct_answer !== null ? strtoupper($q->correct_answer) : null,
                'explanation' => $q->explanation,
            ]);

        return Inertia::render('Admin/PretestQuestions/Index', [
            'searchQuery' => $searchQuery,
            'questions' => $questions,
            'totalPretestQuestions' => TestQuestion::preTest()->count(),
        ]);
    }

    public function storePretest(StorePretestQuestionRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        TestQuestion::create([
            'question_type' => TestQuestion::TYPE_PRETEST,
            'answer_format' => $validated['answer_format'],
            'module_target' => null,
            'question_text' => $validated['question_text'],
            'options' => $validated['options'],
            'correct_answer' => $validated['answer_format'] === TestQuestion::FORMAT_LIKERT ? null : $validated['correct_answer'],
            'explanation' => $validated['explanation'] ?? null,
        ]);

        return redirect()
            ->route('admin.pretest-questions.index')
            ->with('success', 'Butir soal Pre-Test umum berhasil ditambahkan.');
    }

    public function updatePretest(StorePretestQuestionRequest $request, int $id): RedirectResponse
    {
        $question = TestQuestion::preTest()->findOrFail($id);
        $validated = $request->validated();

        $question->update([
            'answer_format' => $validated['answer_format'],
            'module_target' => null,
            'question_text' => $validated['question_text'],
            'options' => $validated['options'],
            'correct_answer' => $validated['answer_format'] === TestQuestion::FORMAT_LIKERT ? null : $validated['correct_answer'],
            'explanation' => $validated['explanation'] ?? null,
        ]);

        return redirect()
            ->route('admin.pretest-questions.index')
            ->with('success', 'Butir soal Pre-Test umum berhasil diperbarui.');
    }

    public function destroyPretest(int $id): RedirectResponse
    {
        $this->authorizeAdmin();

        $question = TestQuestion::preTest()->findOrFail($id);
        $question->delete();

        return redirect()
            ->route('admin.pretest-questions.index')
            ->with('success', 'Butir soal Pre-Test umum berhasil dihapus.');
    }

    public function indexPosttest(Request $request): Response
    {
        $this->authorizeAdmin();

        $searchQuery = trim((string) $request->query('q', ''));

        $questions = TestQuestion::postTest()
            ->when($searchQuery !== '', function ($query) use ($searchQuery): void {
                $query->where('question_text', 'like', "%{$searchQuery}%");
            })
            ->orderBy('id')
            ->get()
            ->map(fn (TestQuestion $q): array => [
                'id' => $q->id,
                'answer_format' => $q->answer_format ?? TestQuestion::FORMAT_MULTIPLE_CHOICE,
                'question_text' => $q->question_text,
                'options' => $q->options,
                'correct_answer' => $q->correct_answer !== null ? strtoupper($q->correct_answer) : null,
                'explanation' => $q->explanation,
            ]);

        return Inertia::render('Admin/PosttestQuestions/Index', [
            'searchQuery' => $searchQuery,
            'questions' => $questions,
            'totalPosttestQuestions' => TestQuestion::postTest()->count(),
        ]);
    }

    public function storePosttest(StorePosttestQuestionRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        TestQuestion::create([
            'question_type' => TestQuestion::TYPE_POSTTEST,
            'answer_format' => $validated['answer_format'],
            'module_target' => null,
            'question_text' => $validated['question_text'],
            'options' => $validated['options'],
            'correct_answer' => $validated['answer_format'] === TestQuestion::FORMAT_LIKERT ? null : $validated['correct_answer'],
            'explanation' => $validated['explanation'] ?? null,
        ]);

        return redirect()
            ->route('admin.posttest-questions.index')
            ->with('success', 'Butir soal Post-Test umum berhasil ditambahkan.');
    }

    public function updatePosttest(StorePosttestQuestionRequest $request, int $id): RedirectResponse
    {
        $question = TestQuestion::postTest()->findOrFail($id);
        $validated = $request->validated();

        $question->update([
            'answer_format' => $validated['answer_format'],
            'module_target' => null,
            'question_text' => $validated['question_text'],
            'options' => $validated['options'],
            'correct_answer' => $validated['answer_format'] === TestQuestion::FORMAT_LIKERT ? null : $validated['correct_answer'],
            'explanation' => $validated['explanation'] ?? null,
        ]);

        return redirect()
            ->route('admin.posttest-questions.index')
            ->with('success', 'Butir soal Post-Test umum berhasil diperbarui.');
    }

    public function destroyPosttest(int $id): RedirectResponse
    {
        $this->authorizeAdmin();

        $question = TestQuestion::postTest()->findOrFail($id);
        $question->delete();

        return redirect()
            ->route('admin.posttest-questions.index')
            ->with('success', 'Butir soal Post-Test umum berhasil dihapus.');
    }

    public function downloadPretestTemplate(): BinaryFileResponse
    {
        $this->authorizeAdmin();

        $filePath = public_path('templates/format_soal_pretest_sikera.xlsx');
        if (! file_exists($filePath)) {
            abort(404, 'Berkas template soal Pre-Test Excel belum tersedia.');
        }

        return response()->download($filePath, 'Format_Soal_Pretest_SIKERA.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importPretest(
        ImportTestQuestionsRequest $request,
        TestQuestionExcelImportService $importService,
    ): RedirectResponse {
        try {
            $result = $importService->import(
                filePath: $request->file('excel_file')->getRealPath(),
                questionType: TestQuestion::TYPE_PRETEST,
                overwriteExisting: $request->shouldOverwrite(),
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return back()->withErrors([
                'excel_file' => 'Gagal memproses berkas Excel: '.$e->getMessage(),
            ]);
        }

        return redirect()
            ->route('admin.pretest-questions.index')
            ->with('success', $this->buildImportSummaryMessage('Pre-Test', $result));
    }

    public function downloadPosttestTemplate(): BinaryFileResponse
    {
        $this->authorizeAdmin();

        $filePath = public_path('templates/format_soal_posttest_sikera.xlsx');
        if (! file_exists($filePath)) {
            abort(404, 'Berkas template soal Post-Test Excel belum tersedia.');
        }

        return response()->download($filePath, 'Format_Soal_Posttest_SIKERA.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importPosttest(
        ImportTestQuestionsRequest $request,
        TestQuestionExcelImportService $importService,
    ): RedirectResponse {
        try {
            $result = $importService->import(
                filePath: $request->file('excel_file')->getRealPath(),
                questionType: TestQuestion::TYPE_POSTTEST,
                overwriteExisting: $request->shouldOverwrite(),
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return back()->withErrors([
                'excel_file' => 'Gagal memproses berkas Excel: '.$e->getMessage(),
            ]);
        }

        return redirect()
            ->route('admin.posttest-questions.index')
            ->with('success', $this->buildImportSummaryMessage('Post-Test', $result));
    }

    /**
     * @param  array{
     *     created: int,
     *     updated: int,
     *     skipped: int,
     *     total_rows: int,
     *     modules_affected: list<int>
     * }  $result
     */
    private function buildImportSummaryMessage(string $label, array $result): string
    {
        $parts = [];
        if ($result['created'] > 0) {
            $parts[] = $result['created'].' soal baru ditambahkan';
        }
        if ($result['updated'] > 0) {
            $parts[] = $result['updated'].' soal diperbarui';
        }
        if ($result['skipped'] > 0) {
            $parts[] = $result['skipped'].' soal duplikat dilewati';
        }

        $detail = $parts !== [] ? implode(', ', $parts) : 'tidak ada perubahan data';

        return "Unggah soal {$label} selesai: {$detail}.";
    }
}
