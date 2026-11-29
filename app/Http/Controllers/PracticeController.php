<?php

namespace App\Http\Controllers;

use App\Models\Package;
use App\Models\PracticeSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;

class PracticeController extends Controller
{
    public static function isHomeworkWindowOpen(): bool
    {
        // Pengerjaan PR selalu terbuka sesuai jadwal aktif masing-masing paket soal,
        // tanpa batasan penutupan istirahat mingguan yang mengunci paket aktif.
        return true;
    }

    public function index()
    {
        return redirect()->route('user.practice.history');
    }

    public function startRedirect(Package $package)
    {
        return redirect()->route('user.packages.show', $package->id);
    }

    public function start(Request $request, Package $package)
    {
        if (!$package->is_active) {
            return redirect()->route('user.packages.index')
                ->with('error', 'Paket ini belum aktif!');
        }

        $user = Auth::user();
        if ($user && $user->role === 'user') {
            $access = $package->matchesStudent($user);
            if (! $access['allowed']) {
                return redirect()->route('user.packages.index')->with('error', $access['reason']);
            }

            // Cek apakah akses PR dikunci karena belum verifikasi keropak perizinan di Web Induk
            $prAccess = \App\Services\ParentSyncService::checkStudentPrAccess($user);
            if (! $prAccess['allowed']) {
                return redirect()->route('user.packages.index')->with('error', $prAccess['message']);
            }

            if (! self::isHomeworkWindowOpen()) {
                return redirect()->route('user.packages.index')
                    ->with('error', 'Jadwal pengerjaan PR sedang istirahat. Akses dibuka setiap Sabtu pukul 19:00 WIB s.d. Jumat pukul 19:00 WIB.');
            }
        }

        // Cek jadwal pengerjaan
        if ($package->schedule_status === 'expired') {
            return redirect()->route('user.packages.index')
                ->with('error', 'Jadwal pengerjaan paket ini telah berakhir!');
        }

        if ($package->schedule_status === 'upcoming') {
            return redirect()->route('user.packages.index')
                ->with('error', 'Paket ini belum bisa dikerjakan. Silakan tunggu jadwal mulai.');
        }

        $cardId = $request->card_id;

        // 1-attempt restriction: siswa hanya boleh memiliki SESI AKTIF SATU per
        // paket PR, berapapun jumlah kartunya. Sesi lama dilanjutkan, bukan dibuat baru.
        $inProgress = PracticeSession::where('user_id', Auth::id())
            ->where('package_id', $package->id)
            ->where('status', 'in_progress')
            ->latest()
            ->first();

        // Blokir jika sudah mengerjakan (1-attempt restriction: siswa hanya bisa mengerjakan 1 kali setiap pekannya)
        $existingSession = PracticeSession::where('user_id', Auth::id())
            ->where('package_id', $package->id)
            ->where('status', 'completed')
            ->latest()
            ->first();

        if ($existingSession) {
            return redirect()->route('user.practice.show', $existingSession->id)
                ->with('info', 'Tugas PR pekan ini hanya dapat dikerjakan 1 kali dan kamu sudah menyelesaikannya. Berikut hasil tugasmu.');
        }

        if ($inProgress) {
            // Sesi lama dilanjutkan: pakai soal milik kartu sesi tersebut.
            $questions = $package->questionsForAttempt($inProgress->card_id);

            if (empty($questions)) {
                $questions = $package->questionsForAttempt($cardId);
            }

            if (empty($questions)) {
                return redirect()->route('user.packages.index')
                    ->with('error', 'Tidak ada soal pada PR ini!');
            }

            $savedAnswers = [];
            if (! empty($inProgress->answers)) {
                foreach ($inProgress->answers as $idx => $item) {
                    $savedAnswers[$idx] = $item['user_answer'] ?? null;
                }
            }

            return Inertia::render('Practice/PracticeStart', [
                'package' => $package->summary(),
                'questions' => $questions,
                'session' => $inProgress->withoutRelations(),
                'timeLimitMinutes' => 0,
                'savedAnswers' => $savedAnswers,
                'savedCurrentIndex' => null,
                'savedDurationSeconds' => $inProgress->duration_seconds ?? 0,
            ]);
        }

        // Tanpa kunci jawaban: siswa tidak boleh bisa membaca kunci jawaban dari payload.
        $questions = $package->questionsForAttempt($cardId);

        if (empty($questions)) {
            return redirect()->route('user.packages.index')
                ->with('error', 'Tidak ada soal pada PR ini!');
        }

        $session = PracticeSession::create([
            'user_id' => Auth::id(),
            'package_id' => $package->id,
            'card_id' => $cardId,
            'total_question' => count($questions),
            'started_at' => now(),
            'status' => 'in_progress',
            'answers' => [],
        ]);

        return Inertia::render('Practice/PracticeStart', [
            'package' => $package->summary(),
            'questions' => $questions,
            'session' => $session->withoutRelations(),
            'timeLimitMinutes' => 0,
        ]);
    }

    public function submit(Request $request, PracticeSession $session)
    {
        if ($session->user_id !== Auth::id()) {
            return redirect()->back()->with('error', 'Akses ditolak!');
        }

        $user = Auth::user();
        if ($user && $user->role === 'user' && ! self::isHomeworkWindowOpen()) {
            return redirect()->route('user.packages.index')->with('error', 'Jadwal pengerjaan PR sedang istirahat (Sabtu 19:00 - Jumat 19:00 WIB).');
        }

        // Cegah pengumpulan ganda: sesi yang sudah "completed" tidak dinilai
        // ulang, sehingga PR tetap bernilai satu kali percobaan.
        if ($session->status === 'completed') {
            return redirect()->route('user.practice.show', $session->id)
                ->with('info', 'Tugas ini sudah pernah kamu kumpulkan. Nilai akhir tidak dapat diubah.');
        }

        $answers = $request->answers ?? [];
        $package = $session->package;
        $allQuestions = collect($package->questions ?? []);
        if ($session->card_id && $allQuestions->contains('card_id', $session->card_id)) {
            $questions = $allQuestions->where('card_id', $session->card_id)->values()->all();
        } else {
            $questions = $allQuestions->values()->all();
        }

        $correct = 0;
        $wrong = 0;
        $unanswered = 0;
        $results = [];

        foreach ($questions as $index => $question) {
            $userAnswer = $answers[$index] ?? null;
            $questionType = $question['type'] ?? 'pilihan_ganda';

            if (in_array($questionType, ['isian_singkat', 'essay'], true)) {
                $isCorrect = \App\Support\AnswerNormalizer::isMatch(
                    $userAnswer,
                    $question['correct_answer'] ?? '',
                    $question['accepted_answers'] ?? []
                );
            } else {
                $isCorrect = $userAnswer === ($question['correct_answer'] ?? null);
            }

            if ($userAnswer === null) {
                $unanswered++;
            } else if ($isCorrect) {
                $correct++;
            } else {
                $wrong++;
            }

            $resultItem = [
                'question' => $question['question'],
                'options' => $question['options'],
                'type' => $questionType,
                'correct_answer' => $question['correct_answer'],
                'user_answer' => $userAnswer,
                'is_correct' => $isCorrect,
                'image' => $question['image'] ?? null,
                // Selalu simpan explanation di DB supaya bisa ditampilkan nanti jika admin ubah setting
                'explanation' => $question['explanation'] ?? '',
            ];

            $results[] = $resultItem;
        }

        $totalScore = count($questions) > 0 ? ($correct / count($questions)) * 100 : 0;

        $session->update([
            'correct_answer' => $correct,
            'wrong_answer' => $wrong,
            'unanswered' => $unanswered,
            'total_score' => $totalScore,
            'duration_seconds' => $request->duration_seconds ?? 0,
            'finished_at' => now(),
            'status' => 'completed',
            'answers' => $results,
        ]);

        // Kirim laporan hasil belajar PR ke Web Induk kpm-student-smart (tanpa notifikasi ke siswa sendiri)
        $currentUser = Auth::user();
        if ($currentUser && !empty($currentUser->email)) {
            \App\Services\ParentWeeklyReportService::report(
                $currentUser->email,
                (int) round($totalScore),
                true,
                null
            );
        }

        $isExpired = $package && $package->schedule_status === 'expired';

        $showAnswerKey   = $package ? $package->canShowAnswerKey() : true;
        $showExplanation = $package ? $package->canShowExplanation() : false;
        $showScore       = $package ? $package->canShowScore() : true;

        // Sembunyikan kunci jawaban atau pembahasan dari payload jika dinonaktifkan oleh admin
        $results = array_map(function ($item) use ($showAnswerKey, $showExplanation) {
            if (! $showAnswerKey) {
                unset($item['correct_answer']);
            }
            if (! $showExplanation) {
                unset($item['explanation']);
            }
            return $item;
        }, $results);

        return Inertia::render('Practice/PracticeResult', [
            'session' => $session->withoutRelations(),
            'results' => $results,
            'package' => $package ? $package->summary() : null,
            'correct' => $correct,
            'wrong' => $wrong,
            'unanswered' => $unanswered,
            'totalScore' => $totalScore,
            'showAnswerKey' => $showAnswerKey,
            'showExplanation' => $showExplanation,
            'showScore' => $showScore,
            'isDeadlinePassed' => $isExpired,
        ]);
    }

    /**
     * Riwayat siswa mengerjakan tugas PR.
     *
     * Menampilkan seluruh sesi pengerjaan milik siswa yang login, dilengkapi
     * kartu ringkasan, filter (pencarian, paket, bidang, status, rentang waktu,
     * urutan), grafik progres, serta paginasi daftar tugas.
     *
     * Penting: seluruh data diambil HANYA dari sesi milik user yang login.
     * Kolom `answers` tidak pernah ikut dikirim karena memuat kunci jawaban.
     */
    public function history(Request $request)
    {
        $user = Auth::user();

        // Normalisasi filter dari query string (whitelist, tidak dipercaya).
        $filters = [
            'search'  => trim((string) $request->query('search')),
            'status'  => in_array($request->query('status'), ['completed', 'in_progress'], true)
                ? (string) $request->query('status')
                : '',
            'bidang'  => trim((string) $request->query('bidang')),
            'package' => ctype_digit((string) $request->query('package'))
                ? (string) $request->query('package')
                : '',
            'period'  => in_array((string) $request->query('period'), ['7', '30', '90', '365'], true)
                ? (string) $request->query('period')
                : 'all',
            'sort'    => in_array($request->query('sort'), ['newest', 'oldest', 'highest', 'lowest', 'title'], true)
                ? (string) $request->query('sort')
                : 'newest',
        ];

        // Hanya kolom aman yang dipilih: `answers` sengaja tidak diambil.
        $sessions = PracticeSession::query()
            ->where('user_id', $user->id)
            ->with(['package:id,title,bidang,kelas,level,thumbnail,cards'])
            ->get([
                'id', 'package_id', 'card_id', 'total_question', 'correct_answer', 'wrong_answer',
                'unanswered', 'total_score', 'duration_seconds', 'started_at', 'finished_at',
                'status', 'created_at',
            ]);

        // --- Filter ---
        $filtered = $sessions;

        if ($filters['search'] !== '') {
            $needle = mb_strtolower($filters['search']);
            $filtered = $filtered->filter(function ($session) use ($needle) {
                $title = mb_strtolower((string) ($session->package?->title ?? ''));
                $bidang = mb_strtolower((string) ($session->package?->bidang ?? ''));

                return str_contains($title, $needle) || str_contains($bidang, $needle);
            });
        }

        if ($filters['status'] !== '') {
            $filtered = $filtered->filter(fn ($session) => $session->status === $filters['status']);
        }

        if ($filters['bidang'] !== '') {
            $filtered = $filtered->filter(fn ($session) => trim((string) $session->package?->bidang) === $filters['bidang']);
        }

        if ($filters['package'] !== '') {
            $filtered = $filtered->filter(fn ($session) => (string) $session->package_id === $filters['package']);
        }

        if ($filters['period'] !== 'all') {
            $cutoff = now()->subDays((int) $filters['period']);
            $filtered = $filtered->filter(function ($session) use ($cutoff) {
                $moment = $session->finished_at ?? $session->started_at ?? $session->created_at;

                return $moment && $moment->gte($cutoff);
            });
        }

        // --- Urutan ---
        $sorters = [
            'newest'  => fn ($a, $b) => ($b->finished_at ?? $b->created_at)->getTimestamp() <=> ($a->finished_at ?? $a->created_at)->getTimestamp(),
            'oldest'  => fn ($a, $b) => ($a->finished_at ?? $a->created_at)->getTimestamp() <=> ($b->finished_at ?? $b->created_at)->getTimestamp(),
            'highest' => fn ($a, $b) => ((float) ($b->total_score ?? 0)) <=> ((float) ($a->total_score ?? 0)),
            'lowest'  => fn ($a, $b) => ((float) ($a->total_score ?? 0)) <=> ((float) ($b->total_score ?? 0)),
            'title'   => fn ($a, $b) => strcasecmp((string) ($a->package?->title ?? ''), (string) ($b->package?->title ?? '')),
        ];

        $sorted = $filtered
            ->sort($sorters[$filters['sort']])
            ->values();

        $completed = $sorted->where('status', 'completed');

        // --- Kartu ringkasan (dihitung dari data yang sedang difilter) ---
        $totalQuestions = (int) $completed->sum('total_question');
        $correctTotal = (int) $completed->sum('correct_answer');
        $wrongTotal = (int) $completed->sum('wrong_answer');
        $unansweredTotal = (int) $completed->sum('unanswered');

        $stats = [
            'total_sessions'         => $sorted->count(),
            'completed'              => $completed->count(),
            'in_progress'            => $sorted->where('status', 'in_progress')->count(),
            'avg_score'              => $completed->count() > 0 ? round((float) $completed->avg('total_score'), 1) : 0.0,
            'best_score'             => $completed->count() > 0 ? round((float) $completed->max('total_score'), 1) : 0.0,
            'lowest_score'           => $completed->count() > 0 ? round((float) $completed->min('total_score'), 1) : 0.0,
            'total_questions'        => $totalQuestions,
            'correct'                => $correctTotal,
            'wrong'                  => $wrongTotal,
            'unanswered'             => $unansweredTotal,
            'accuracy'               => $totalQuestions > 0 ? round($correctTotal / $totalQuestions * 100, 1) : 0.0,
            'total_duration_seconds' => (int) $sorted->sum('duration_seconds'),
            'packages_done'          => $completed->pluck('package_id')->unique()->count(),
        ];

        // --- Grafik 1: progres nilai setiap pengerjaan (chronological) ---
        $progress = $completed
            ->sortBy(fn ($session) => ($session->finished_at ?? $session->created_at)->getTimestamp())
            ->map(fn ($session) => [
                'date'    => ($session->finished_at ?? $session->created_at)->format('d M'),
                'score'   => round((float) $session->total_score, 1),
                'package' => $session->package?->title ?? 'Tugas PR',
            ])
            ->values();

        // --- Grafik 2: rata-rata nilai per paket tugas ---
        $packageChart = $completed
            ->groupBy(fn ($session) => $session->package?->title ?? 'Tugas Lainnya')
            ->map(fn ($group, $name) => [
                'name'     => $name,
                'attempts' => $group->count(),
                'avg'      => round((float) $group->avg('total_score'), 1),
                'best'     => round((float) $group->max('total_score'), 1),
            ])
            ->sortByDesc('attempts')
            ->take(8)
            ->values();

        // --- Grafik 3: distribusi predikat nilai ---
        $gradeLabels = ['Sangat Baik', 'Baik', 'Cukup', 'Perlu Latihan'];
        $gradeValues = [0, 0, 0, 0];
        foreach ($completed as $session) {
            $score = (float) $session->total_score;
            if ($score >= 90) {
                $gradeValues[0]++;
            } elseif ($score >= 75) {
                $gradeValues[1]++;
            } elseif ($score >= 60) {
                $gradeValues[2]++;
            } else {
                $gradeValues[3]++;
            }
        }

        // --- Opsi filter (berasal dari riwayat siswa itu sendiri) ---
        $ownPackages = $sessions->pluck('package')->filter()->unique('id')->values();

        $packageOptions = $ownPackages
            ->map(fn ($pkg) => [
                'id'     => $pkg->id,
                'title'  => $pkg->title,
                'bidang' => $pkg->bidang,
            ])
            ->sortBy('title')
            ->values();

        $bidangOptions = $packageOptions
            ->pluck('bidang')
            ->filter(fn ($value) => trim((string) $value) !== '')
            ->unique()
            ->sort()
            ->values();

        // --- Paginasi daftar tugas ---
        $perPage = 9;
        $total = $sorted->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min((int) $request->query('page', 1), $lastPage);

        $rows = $sorted->map(function ($session) {
            $pkg = $session->package;
            $cardTitle = null;

            if ($session->card_id && $pkg) {
                $card = collect($pkg->cards ?? [])->firstWhere('id', $session->card_id);
                $cardTitle = $card['title'] ?? null;
            }

            $moment = $session->finished_at ?? $session->created_at;

            return [
                'id'               => $session->id,
                'status'           => $session->status,
                'score'            => round((float) $session->total_score, 1),
                'total_question'   => (int) $session->total_question,
                'correct'          => (int) $session->correct_answer,
                'wrong'            => (int) $session->wrong_answer,
                'unanswered'       => (int) $session->unanswered,
                'duration_seconds' => (int) $session->duration_seconds,
                'started_at'       => $session->started_at?->toIso8601String(),
                'finished_at'      => $session->finished_at?->toIso8601String(),
                'date_label'       => $moment ? $moment->format('d M Y H:i') : '-',
                'card_title'       => $cardTitle,
                'package'          => $pkg ? [
                    'id'        => $pkg->id,
                    'title'     => $pkg->title,
                    'bidang'    => $pkg->bidang,
                    'kelas'     => $pkg->kelas,
                    'level'     => $pkg->level,
                    'thumbnail' => $pkg->thumbnail,
                ] : null,
            ];
        })->values();

        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
            $rows->forPage($currentPage, $perPage)->values(),
            $total,
            $perPage,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return Inertia::render('Practice/RiwayatTugas', [
            'sessions' => $paginator,
            'stats' => $stats,
            'charts' => [
                'progress' => $progress,
                'packages' => $packageChart,
                'grades' => [
                    'labels' => $gradeLabels,
                    'values' => $gradeValues,
                ],
            ],
            'filterOptions' => [
                'packages' => $packageOptions,
                'bidangs' => $bidangOptions,
            ],
            'filters' => $filters,
        ]);
    }

    public function show(PracticeSession $session)
    {
        if ($session->user_id !== Auth::id()) {
            return redirect()->route('user.packages.index')->with('error', 'Akses ditolak!');
        }

        $package = $session->package;

        if ($session->status === 'in_progress') {
            $questions = $package->questionsForAttempt($session->card_id);

            $savedAnswers = [];
            if (!empty($session->answers)) {
                foreach ($session->answers as $idx => $item) {
                    $savedAnswers[$idx] = $item['user_answer'] ?? null;
                }
            }

            return Inertia::render('Practice/PracticeStart', [
                'package' => $package->summary(),
                'questions' => $questions,
                'session' => $session->withoutRelations(),
                'timeLimitMinutes' => 0,
                'savedAnswers' => $savedAnswers,
                'savedCurrentIndex' => null,
                'savedDurationSeconds' => $session->duration_seconds ?? 0,
            ]);
        }

        $results = $session->answers ?? [];
        $isExpired = $package && $package->schedule_status === 'expired';

        $showAnswerKey   = $package ? $package->canShowAnswerKey() : true;
        $showExplanation = $package ? $package->canShowExplanation() : false;
        $showScore       = $package ? $package->canShowScore() : true;

        // Sembunyikan kunci jawaban atau pembahasan dari payload jika dinonaktifkan oleh admin
        $results = array_map(function ($item) use ($showAnswerKey, $showExplanation) {
            if (! $showAnswerKey) {
                unset($item['correct_answer']);
            }
            if (! $showExplanation) {
                unset($item['explanation']);
            }
            return $item;
        }, $results);

        return Inertia::render('Practice/PracticeShow', [
            'session' => $session->withoutRelations(),
            'results' => $results,
            'showAnswerKey' => $showAnswerKey,
            'showExplanation' => $showExplanation,
            'showScore' => $showScore,
            'isDeadlinePassed' => $isExpired,
        ]);
    }

    public function saveAnswers(Request $request, PracticeSession $session)
    {
        if ($session->user_id !== Auth::id()) {
            return response()->json(['error' => 'Akses ditolak!'], 403);
        }

        $user = Auth::user();
        if ($user && $user->role === 'user' && ! self::isHomeworkWindowOpen()) {
            return response()->json(['error' => 'Jadwal pengerjaan PR sedang istirahat (Sabtu 19:00 - Jumat 19:00 WIB).'], 403);
        }

        if ($session->status !== 'in_progress') {
            return response()->json(['error' => 'Sesi sudah selesai.'], 422);
        }

        $answers = $request->answers ?? [];

        $package = $session->package;
        $allQuestions = collect($package->questions ?? []);
        if ($session->card_id && $allQuestions->contains('card_id', $session->card_id)) {
            $questions = $allQuestions->where('card_id', $session->card_id)->values()->all();
        } else {
            $questions = $allQuestions->values()->all();
        }

        $results = [];
        $correct = 0;
        $wrong = 0;
        $unanswered = 0;

        foreach ($questions as $index => $question) {
            $userAnswer = $answers[$index] ?? null;
            $questionType = $question['type'] ?? 'pilihan_ganda';

            if ($questionType === 'isian_singkat') {
                $isCorrect = strtolower(trim($userAnswer ?? '')) === strtolower(trim($question['correct_answer']));
            } else {
                $isCorrect = $userAnswer === $question['correct_answer'];
            }

            if ($userAnswer === null) {
                $unanswered++;
            } else if ($isCorrect) {
                $correct++;
            } else {
                $wrong++;
            }

            // Autosave hanya butuh informasi untuk melanjutkan sesi, bukan
            // penilaian. `correct_answer`, `is_correct`, dan `explanation`
            // SENGAJA tidak disimpan di sini: kalau ikut tersimpan, payload
            // `session` pada halaman Kerjakan akan membocorkan kunci jawaban
            // di tengah pengerjaan. Penilaian final dihitung ulang oleh
            // submit() dari jawaban yang dikirim pengguna.
            $results[] = [
                'question' => $question['question'],
                'options' => $question['options'],
                'type' => $questionType,
                'user_answer' => $userAnswer,
                'image' => $question['image'] ?? null,
            ];
        }

        $session->update([
            'answers' => $results,
            'correct_answer' => $correct,
            'wrong_answer' => $wrong,
            'unanswered' => $unanswered,
            'duration_seconds' => $request->duration_seconds ?? $session->duration_seconds,
        ]);

        return response()->json(['success' => true, 'saved_at' => now()->toISOString()]);
    }

    public function statistics()
    {
        return redirect()->route('user.dashboard');
    }
}
