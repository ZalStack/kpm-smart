<?php

namespace Tests\Feature;

use App\Models\Package;
use App\Models\PracticeSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Menu "Riwayat Siswa Mengerjakan Tugas PR" (role user/siswa).
 *
 * Halaman baru ini wajib:
 *  - hanya menampilkan sesi milik siswa yang login,
 *  - tidak pernah membocorkan kunci jawaban (kolom `answers`),
 *  - menghormati filter status, pencarian, dan rentang waktu,
 *  - tidak bisa dibuka oleh tamu maupun akun admin/guru.
 */
class RiwayatTugasTest extends TestCase
{
    use RefreshDatabase;

    private function makeStudent(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'user',
            'is_active' => true,
            'bidang' => 'MTK',
        ], $attributes));
    }

    private function makePackage(string $title = 'PR Matematika Pekan 1'): Package
    {
        return Package::create([
            'title' => $title,
            'description' => 'Deskripsi tugas',
            'bidang' => 'MTK',
            'is_active' => true,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(5),
            'cards' => [['id' => 'card-1', 'title' => 'Bagian A']],
            'questions' => [
                [
                    'id' => 'q1',
                    'card_id' => 'card-1',
                    'question' => '1 + 1 = ?',
                    'options' => ['2', '3'],
                    'correct_answer' => '2',
                    'type' => 'pilihan_ganda',
                ],
            ],
        ]);
    }

    private function makeSession(User $user, Package $package, array $attributes = []): PracticeSession
    {
        return PracticeSession::create(array_merge([
            'user_id' => $user->id,
            'package_id' => $package->id,
            'card_id' => 'card-1',
            'total_question' => 10,
            'correct_answer' => 8,
            'wrong_answer' => 2,
            'unanswered' => 0,
            'total_score' => 80,
            'duration_seconds' => 300,
            'started_at' => now()->subHour(),
            'finished_at' => now(),
            'status' => 'completed',
            // Sengaja berisi kunci jawaban: tidak boleh ikut terkirim ke browser.
            'answers' => [
                [
                    'question' => '1 + 1 = ?',
                    'correct_answer' => '2',
                    'explanation' => 'RAHASIA-JAWABAN',
                    'user_answer' => '2',
                    'is_correct' => true,
                ],
            ],
        ], $attributes));
    }

    public function test_student_can_open_the_new_riwayat_menu(): void
    {
        $student = $this->makeStudent();
        $package = $this->makePackage();
        $this->makeSession($student, $package);

        $response = $this->actingAs($student)->get(route('user.riwayat'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Practice/RiwayatTugas')
            ->where('sessions.total', 1)
            ->where('stats.completed', 1)
            ->where('stats.avg_score', 80)
            ->has('charts.progress', 1)
            ->has('charts.packages', 1)
            ->has('filterOptions.packages', 1)
        );
    }

    public function test_page_only_contains_sessions_of_the_logged_in_student(): void
    {
        $me = $this->makeStudent();
        $other = $this->makeStudent(['bidang' => 'IPA']);

        $package = $this->makePackage();
        $this->makeSession($me, $package, [
            'total_score' => 70,
            'started_at' => now()->subDays(2),
            'finished_at' => now()->subDays(2),
        ]);
        $mine = $this->makeSession($me, $package, [
            'total_score' => 95,
            'started_at' => now()->subHour(),
            'finished_at' => now(),
        ]);
        $this->makeSession($other, $package, [
            'total_score' => 100,
            'started_at' => now()->subDays(2),
            'finished_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($me)->get(route('user.riwayat'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Practice/RiwayatTugas')
            ->where('sessions.total', 2)
            ->where('stats.total_sessions', 2)
            ->where('stats.best_score', 95)
            ->where('sessions.data.0.id', $mine->id)
        );
    }

    public function test_answer_key_and_explanation_never_reach_the_browser(): void
    {
        $student = $this->makeStudent();
        $package = $this->makePackage();
        $this->makeSession($student, $package);

        $response = $this->actingAs($student)->get(route('user.riwayat'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Practice/RiwayatTugas')
            ->missing('sessions.data.0.answers')
            ->missing('sessions.data.0.correct_answer')
        );

        $this->assertStringNotContainsString('RAHASIA-JAWABAN', $response->getContent());
        $this->assertStringNotContainsString('"correct_answer"', $response->getContent());
    }

    public function test_status_filter_returns_only_matching_sessions(): void
    {
        $student = $this->makeStudent();
        $package = $this->makePackage();
        $this->makeSession($student, $package);
        $running = $this->makeSession($student, $package, [
            'status' => 'in_progress',
            'finished_at' => null,
            'total_score' => 0,
        ]);

        $response = $this->actingAs($student)
            ->get(route('user.riwayat') . '?status=in_progress');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Practice/RiwayatTugas')
            ->where('sessions.total', 1)
            ->where('sessions.data.0.id', $running->id)
            ->where('filters.status', 'in_progress')
            ->where('stats.in_progress', 1)
            ->where('stats.completed', 0)
        );
    }

    public function test_search_filter_matches_package_title(): void
    {
        $student = $this->makeStudent();
        $math = $this->makePackage('PR Matematika Pekan 1');
        $science = $this->makePackage('PR IPA Pekan 2');

        $this->makeSession($student, $science);
        $this->makeSession($student, $math);

        $response = $this->actingAs($student)
            ->get(route('user.riwayat') . '?search=Matematika');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Practice/RiwayatTugas')
            ->where('sessions.total', 1)
            ->where('sessions.data.0.package.title', 'PR Matematika Pekan 1')
            ->where('filters.search', 'Matematika')
        );
    }

    public function test_period_filter_drops_sessions_outside_the_range(): void
    {
        $student = $this->makeStudent();
        $package = $this->makePackage();

        $this->makeSession($student, $package, [
            'finished_at' => now()->subDays(30),
            'started_at' => now()->subDays(30),
        ]);
        $recent = $this->makeSession($student, $package, ['total_score' => 90]);

        $response = $this->actingAs($student)
            ->get(route('user.riwayat') . '?period=7');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Practice/RiwayatTugas')
            ->where('sessions.total', 1)
            ->where('sessions.data.0.id', $recent->id)
            ->where('filters.period', '7')
        );
    }

    public function test_stats_follow_the_active_filter(): void
    {
        $student = $this->makeStudent();
        $package = $this->makePackage();

        $this->makeSession($student, $package, ['total_score' => 60]);
        $this->makeSession($student, $package, ['total_score' => 100]);

        $response = $this->actingAs($student)
            ->get(route('user.riwayat') . '?search=Tidak%20Ada%20Judulnya');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Practice/RiwayatTugas')
            ->where('sessions.total', 0)
            ->where('stats.total_sessions', 0)
            ->where('stats.avg_score', 0)
            ->where('stats.best_score', 0)
        );
    }

    public function test_legacy_history_route_renders_the_same_page(): void
    {
        $student = $this->makeStudent();
        $this->makeSession($student, $this->makePackage());

        $response = $this->actingAs($student)->get(route('user.practice.history'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page->component('Practice/RiwayatTugas'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('user.riwayat'))->assertRedirect(route('login'));
    }

    public function test_admin_cannot_open_the_student_riwayat_menu(): void
    {
        $admin = $this->makeStudent(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('user.riwayat'))
            ->assertRedirect(route('admin.dashboard'));
    }
}
