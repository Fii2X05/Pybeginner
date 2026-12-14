<?php

namespace Tests\Unit;

use App\Models\User;
use App\Notifications\AdminActivityNotification;
use App\Services\AdminNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Memastikan notifyAdmins hanya mengirim notifikasi database kepada user dengan role admin.
     */
    public function test_notify_admins_sends_database_notification_only_to_admin_users(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $otherAdmin = User::factory()->create(['role' => 'admin']);
        $learner = User::factory()->create(['role' => 'learner']);

        $service = new AdminNotificationService;
        $service->notifyAdmins(
            'new_student',
            'Siswa baru mendaftar',
            'Sukma telah bergabung.',
            '/admin/siswa/1',
        );

        Notification::assertSentTo(
            [$admin, $otherAdmin],
            AdminActivityNotification::class,
            function (AdminActivityNotification $notification) use ($admin): bool {
                $payload = $notification->toArray($admin);

                return $notification->via($admin) === ['database']
                    && $payload['type'] === 'new_student'
                    && $payload['title'] === 'Siswa baru mendaftar'
                    && $payload['message'] === 'Sukma telah bergabung.'
                    && $payload['url'] === '/admin/siswa/1';
            }
        );

        Notification::assertNotSentTo($learner, AdminActivityNotification::class);
    }

    /**
     * Memastikan notifyJudge0Failure mengirim peringatan rate limit untuk status 429 dan menahan duplikat dalam cache.
     */
    public function test_notify_judge0_failure_sends_warning_for_429_and_throttles_duplicates(): void
    {
        Notification::fake();
        Cache::flush();

        $admin = User::factory()->create(['role' => 'admin']);

        $service = new AdminNotificationService;
        $service->notifyJudge0Failure(429);
        $service->notifyJudge0Failure(429);

        Notification::assertSentToTimes($admin, AdminActivityNotification::class, 1);
        Notification::assertSentTo(
            $admin,
            AdminActivityNotification::class,
            fn (AdminActivityNotification $notification): bool => $notification->toArray($admin)['type'] === 'system_warning'
                && $notification->toArray($admin)['title'] === 'Batas layanan Judge0 tercapai'
        );
    }

    /**
     * Memastikan notifyJudge0Failure mengirim notifikasi error sistem saat status selain 429.
     */
    public function test_notify_judge0_failure_sends_system_error_for_non_429_status(): void
    {
        Notification::fake();
        Cache::flush();

        $admin = User::factory()->create(['role' => 'admin']);

        $service = new AdminNotificationService;
        $service->notifyJudge0Failure(503);

        Notification::assertSentTo(
            $admin,
            AdminActivityNotification::class,
            fn (AdminActivityNotification $notification): bool => $notification->toArray($admin)['type'] === 'system_error'
                && $notification->toArray($admin)['title'] === 'Layanan Judge0 bermasalah'
        );
    }
}
