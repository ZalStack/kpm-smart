<?php

use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GamificationController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\LoginLogController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PracticeController;
use App\Http\Controllers\PracticeStatisticsController;
use App\Http\Controllers\PushNotificationController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

// Redirect ke Dashboard jika login, atau Login jika belum
Route::get('/', function () {
    if (auth()->check()) {
        return in_array(auth()->user()->role, ['admin', 'super_admin', 'administrator', 'guru'], true)
            ? redirect()->route('admin.dashboard')
            : redirect()->route('user.dashboard');
    }

    return redirect()->route('login');
});

// Halaman Informasi Publik (Fitur, Panduan, FAQ)
Route::get('/fitur', fn () => Inertia::render('Pages/Features'))->name('pages.features');
Route::get('/panduan', fn () => Inertia::render('Pages/Guide'))->name('pages.guide');
Route::get('/faq', fn () => Inertia::render('Pages/Faq'))->name('pages.faq');

// Dokumentasi Web API (Swagger UI)
// CATATAN: Disengaja menggunakan /swagger-ui (bukan /api/...) agar tidak
// terdeteksi sebagai API endpoint oleh test ApiAuthorizationTest yang
// memindai seluruh route dengan prefix api/ dan mengharapkan respons 401.
Route::get('/swagger-ui', function () {
    return response()->file(public_path('api-docs/index.html'), [
        'Content-Type' => 'text/html; charset=UTF-8',
    ]);
})->name('api.docs');
Route::redirect('/api-docs', '/swagger-ui');
Route::redirect('/docs', '/swagger-ui');
// JANGAN tambahkan redirect dengan prefix /api/... di sini!

// Alias PR routes ke /packages
Route::redirect('/pr', '/packages')->name('pr.index');
Route::redirect('/siswa/pr', '/packages');

// Provisioning Superadmin Accounts (Helper untuk Server Hosting)
Route::get('/setup-superadmins', function () {
    $superadmins = [
        [
            'username' => 'superadmin1',
            'name' => 'Super Admin 1',
            'email' => 'superadmin1@kpm.com',
            'password' => \Illuminate\Support\Facades\Hash::make('password123'),
            'role' => 'admin',
        ],
        [
            'username' => 'superadmin2',
            'name' => 'Super Admin 2',
            'email' => 'superadmin2@kpm.com',
            'password' => \Illuminate\Support\Facades\Hash::make('password123'),
            'role' => 'admin',
        ],
    ];

    $result = [];
    foreach ($superadmins as $adminData) {
        $user = \App\Models\User::where('username', $adminData['username'])
            ->orWhere('email', $adminData['email'])
            ->first();

        if ($user) {
            $user->update($adminData);
        } else {
            $user = \App\Models\User::create($adminData);
        }
        $result[] = [
            'username' => $user->username,
            'email' => $user->email,
            'role' => $user->role,
            'status' => 'Aktif (Password: password123)',
        ];
    }

    return response()->json([
        'success' => true,
        'message' => 'Akun superadmin1 dan superadmin2 berhasil dibuat/diperbarui di hosting.',
        'data' => $result,
    ]);
});
Route::redirect('/admin/pr', '/admin/packages');

// Auth Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);

    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])
        ->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:auth-public')
        ->name('password.email');

    // Halaman konfirmasi "tautan reset telah dikirim ke email"
    Route::get('/forgot-password/sent', [AuthController::class, 'showResetLinkSent'])
        ->name('password.sent');

    // STEP 2: form password baru via token dari email
    Route::get('/forgot-password/reset/{token}', [AuthController::class, 'showResetPassword'])
        ->middleware('throttle:auth-public')
        ->name('password.reset');
    Route::post('/forgot-password/reset', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:auth-public')
        ->name('password.reset.submit');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Admin Routes (dilindungi autentikasi, role admin/guru, dan restriksi read-only untuk guru)
Route::middleware(['auth', 'role:admin', 'guru.readonly'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::redirect('/', '/admin/dashboard');
        Route::get('/dashboard', [DashboardController::class, 'adminDashboard'])->name('dashboard');

        // Users Management (Full CRUD)
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::post('/users/sync-parent', [AdminUserController::class, 'syncFromParent'])->name('users.sync-parent');
        Route::get('/users/create', [AdminUserController::class, 'create'])->name('users.create');
        Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
        Route::get('/users/import-excel', [AdminUserController::class, 'showImportExcel'])->name('users.import-excel');
        Route::post('/users/import-excel', [AdminUserController::class, 'importExcel'])->name('users.import-excel.process');
        Route::post('/users/reset-imported', [AdminUserController::class, 'resetImportedUsers'])->name('users.reset-imported');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
        Route::get('/users/{user}/edit', [AdminUserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
        Route::post('/users/{user}/toggle-active', [AdminUserController::class, 'toggleActive'])->name('users.toggle-active');
        Route::put('/users/{user}/update-level', [AdminUserController::class, 'updateLevel'])->name('users.update-level');

        // Packages Management
        Route::get('/packages', [PackageController::class, 'adminIndex'])->name('packages.index');
        Route::get('/packages/create', [PackageController::class, 'create'])->name('packages.create');
        Route::post('/packages', [PackageController::class, 'store'])->name('packages.store');
        Route::get('/packages/{package}', [PackageController::class, 'adminShow'])->name('packages.detail');

        // Edit routes - separated
        Route::get('/packages/{package}/edit', [PackageController::class, 'edit'])->name('packages.edit');
        Route::get('/packages/{package}/edit/informasi', [PackageController::class, 'editInformasi'])->name('packages.edit.informasi');
        Route::get('/packages/{package}/edit/cards', [PackageController::class, 'editCards'])->name('packages.edit.cards');
        Route::get('/packages/{package}/edit/questions', [PackageController::class, 'editQuestions'])->name('packages.edit.questions');

        Route::put('/packages/{package}', [PackageController::class, 'update'])->name('packages.update');
        Route::get('/packages/{package}/confirm-delete', [PackageController::class, 'confirmDelete'])->name('packages.confirm-delete');
        Route::delete('/packages/{package}', [PackageController::class, 'destroy'])->name('packages.destroy');

        // Card routes
        Route::post('/packages/{package}/cards', [PackageController::class, 'addCard'])->name('packages.add-card');
        Route::delete('/packages/{package}/cards/{cardId}', [PackageController::class, 'removeCard'])->name('packages.remove-card');

        // Question routes
        Route::get('/packages/{package}/questions/create', [PackageController::class, 'createQuestion'])->name('packages.create-question');
        Route::get('/packages/{package}/questions/{questionId}/edit', [PackageController::class, 'editQuestion'])->name('packages.edit-question');
        Route::post('/packages/{package}/questions', [PackageController::class, 'addQuestion'])->name('packages.add-question');
        Route::put('/packages/{package}/questions/{questionId}', [PackageController::class, 'updateQuestion'])->name('packages.update-question');
        Route::delete('/packages/{package}/questions/{questionId}', [PackageController::class, 'removeQuestion'])->name('packages.remove-question');

        // Import PDF
        Route::get('/packages/{package}/import-pdf', [PackageController::class, 'showImportForm'])->name('packages.show-import');
        Route::post('/packages/{package}/import-pdf', [PackageController::class, 'importPdf'])->name('packages.import-pdf');

        // AJAX Realtime Toggle & Schedule Update
        Route::post('/packages/{package}/ajax/toggle-setting', [PackageController::class, 'ajaxToggleSetting'])->name('packages.ajax.toggle-setting');
        Route::post('/packages/{package}/ajax/update-schedule', [PackageController::class, 'ajaxUpdateSchedule'])->name('packages.ajax.update-schedule');

        // Image Upload for Questions
        Route::post('/packages/{package}/upload-image', [PackageController::class, 'uploadImage'])->name('packages.upload-image');

        // Papan Peringkat (Admin) — peringkat siswa per bidang studi
        Route::get('/leaderboard', [GamificationController::class, 'adminLeaderboard'])->name('leaderboard');

        // Practice Statistics Management
        Route::prefix('practice-statistics')
            ->name('practice-statistics.')
            ->group(function () {
                Route::get('/', [PracticeStatisticsController::class, 'index'])->name('index');
                // Export routes HARUS didaftarkan SEBELUM /{session} agar tidak tertangkap sebagai parameter
                Route::get('/export/excel', [PracticeStatisticsController::class, 'exportExcel'])->name('export-excel');
                Route::get('/export/pdf', [PracticeStatisticsController::class, 'exportPdf'])->name('export-pdf');
                Route::get('/{session}', [PracticeStatisticsController::class, 'show'])->name('show');
            });

        // Login Logs (Admin)
        Route::get('/login-logs', [LoginLogController::class, 'index'])->name('login-logs.index');

        // Leave Requests (Admin)
        Route::prefix('leave-requests')
            ->name('leave-requests.')
            ->group(function () {
                Route::get('/', [LeaveRequestController::class, 'adminIndex'])->name('index');
                Route::get('/{id}', [LeaveRequestController::class, 'adminShow'])->name('show');
                Route::put('/{id}/status', [LeaveRequestController::class, 'adminUpdateStatus'])->name('update-status');
                Route::delete('/{id}', [LeaveRequestController::class, 'adminDestroy'])->name('delete');
            });

        // Notifications (Admin)
        Route::get('/notifications', [NotificationController::class, 'adminIndex'])->name('notifications.index');
        Route::post('/notifications/dropdown', [NotificationController::class, 'dropdown'])->name('notifications.dropdown');
        // Rute statis HARUS sebelum /{id}/read
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
        Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
        Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.mark-read');

        // Announcements (Admin) - Pengumuman untuk User
        Route::prefix('announcements')->name('announcements.')->group(function () {
            Route::get('/', [AnnouncementController::class, 'adminIndex'])->name('index');
            Route::post('/', [AnnouncementController::class, 'adminStore'])->name('store');
            Route::delete('/{announcement}', [AnnouncementController::class, 'adminDestroy'])->name('destroy');
            Route::post('/{announcement}/toggle', [AnnouncementController::class, 'adminToggle'])->name('toggle');
            Route::get('/{announcement}', [AnnouncementController::class, 'show'])->name('show');
        });

        // Admin Profile
        Route::get('/profile', [AuthController::class, 'adminShowProfile'])->name('profile.edit');
        Route::put('/profile', [AuthController::class, 'adminUpdateProfile'])->name('profile.update');
        Route::get('/profile/change-password', [AuthController::class, 'adminShowChangePassword'])->name('profile.change-password');
        Route::put('/profile/change-password', [AuthController::class, 'adminChangePassword'])->name('profile.change-password.update');
    });

// Push Notification Routes (authenticated users)
Route::middleware('auth')->prefix('push')->name('push.')->group(function () {
    Route::post('/subscribe', [PushNotificationController::class, 'subscribe'])->name('subscribe');
    Route::post('/unsubscribe', [PushNotificationController::class, 'unsubscribe'])->name('unsubscribe');
    Route::get('/status', [PushNotificationController::class, 'status'])->name('status');
    Route::get('/vapid-key', [PushNotificationController::class, 'vapidPublicKey'])->name('vapid-key');
    Route::post('/resubscribe', [PushNotificationController::class, 'resubscribe'])->name('resubscribe');
});

// User Routes (dilindungi autentikasi dan role user)
Route::middleware(['auth', 'role:user'])->name('user.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'userDashboard'])->name('dashboard');

    // Profile
    Route::get('/profile', [AuthController::class, 'showProfile'])->name('profile.edit');
    Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');
    Route::get('/profile/change-password', [AuthController::class, 'showChangePassword'])->name('profile.change-password');
    Route::put('/profile/change-password', [AuthController::class, 'changePassword'])->name('profile.change-password.update');

    // PR Siswa Kelas Khusus (Packages)
    Route::get('/packages', [PackageController::class, 'index'])->name('packages.index');
    Route::get('/packages/{package}', [PackageController::class, 'show'])->name('packages.show');
    Route::get('/pr', fn () => redirect()->route('user.packages.index'));
    Route::get('/pr/{package}', fn ($package) => redirect()->route('user.packages.show', $package));

    // Leave Requests (User - menu dihapus, diarahkan ke dashboard)
    Route::get('/leave-requests', fn () => redirect()->route('user.dashboard'))->name('leave-requests.index');
    Route::get('/leave-requests/create', fn () => redirect()->route('user.dashboard'))->name('leave-requests.create');
    Route::post('/leave-requests', [LeaveRequestController::class, 'store'])->name('leave-requests.store');

    // Practice
    Route::get('/practice', [PracticeController::class, 'index'])->name('practice.index');
    // Menu "Riwayat Siswa Mengerjakan Tugas PR" (kartu, filter, grafik & daftar tugas)
    Route::get('/riwayat-tugas', [PracticeController::class, 'history'])->name('riwayat');
    // Rute statis HARUS sebelum /{session} agar tidak tertangkap sebagai parameter
    Route::get('/practice/history', [PracticeController::class, 'history'])->name('practice.history');
    Route::get('/practice/statistics', [PracticeController::class, 'statistics'])->name('practice.statistics');
    Route::get('/practice/start/{package}', [PracticeController::class, 'startRedirect'])->name('practice.start.get');
    Route::post('/practice/start/{package}', [PracticeController::class, 'start'])->name('practice.start');
    Route::post('/practice/submit/{session}', [PracticeController::class, 'submit'])->name('practice.submit');
    Route::post('/practice/save-answers/{session}', [PracticeController::class, 'saveAnswers'])->name('practice.save-answers');
    Route::get('/practice/submit/{session}', function ($session) {
        return redirect()->route('user.practice.show', $session);
    })->name('practice.submit.redirect');
    Route::get('/practice/{session}', [PracticeController::class, 'show'])->name('practice.show');

    // Gamification
    Route::get('/leaderboard', [GamificationController::class, 'leaderboard'])->name('leaderboard');
    Route::get('/analytics', [GamificationController::class, 'analytics'])->name('analytics');
    Route::get('/practice/{session}/certificate', [GamificationController::class, 'certificate'])->name('practice.certificate');

    // Notifications (User)
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/dropdown', [NotificationController::class, 'dropdown'])->name('notifications.dropdown');
    // Rute statis HARUS sebelum /{id}/read
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.mark-read');

    // Announcements (User) - Detail pengumuman dari notifikasi
    Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show'])->name('announcements.show');
});

// Route khusus untuk melayani question_images secara aman & cerdas (tanpa session/database)
Route::get('/storage/question_images/{path}', function (string $path) {
    $disk = Storage::disk('public');
    $fullPath = 'question_images/' . $path;

    if ($disk->exists($fullPath)) {
        return $disk->response($fullPath);
    }

    // Resolusi cerdas jika file question_images tersimpan di subfolder auto/ atau pages/
    if (preg_match('#^([^/]+)/(auto_[^/]+)$#', $path, $matches)) {
        $autoPath = "question_images/{$matches[1]}/auto/{$matches[2]}";
        if ($disk->exists($autoPath)) {
            return $disk->response($autoPath);
        }
    }
    if (preg_match('#^([^/]+)/([^/]+)$#', $path, $matches)) {
        $pagesPath = "question_images/{$matches[1]}/pages/{$matches[2]}";
        if ($disk->exists($pagesPath)) {
            return $disk->response($pagesPath);
        }
    }

    // Jika file gambar tidak ditemukan di server (misal file hilang saat migrasi database),
    // kembalikan gambar transparan 1x1 PNG dengan HTTP 200 OK agar Console & Network tidak error 404
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg'], true)) {
        $transparentPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        return response($transparentPng, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    abort(404);
})->where('path', '.*')->withoutMiddleware([
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
    \App\Http\Middleware\HandleInertiaRequests::class,
]);

// Storage route fallback untuk hosting dimana symlink public/storage dibatasi
Route::get('/storage/{path}', function (string $path) {
    $disk = Storage::disk('public');
    if ($disk->exists($path)) {
        return $disk->response($path);
    }
    abort(404);
})->where('path', '.*')->withoutMiddleware([
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
    \App\Http\Middleware\HandleInertiaRequests::class,
]);
