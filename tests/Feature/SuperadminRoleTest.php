<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PanelPermissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SuperadminRoleTest extends TestCase
{
    use DatabaseTransactions;

    private function superadmin(): User
    {
        $this->seed();
        $user = User::factory()->create();
        $user->assignRole('superadmin');

        return $user;
    }

    public function test_superadmin_role_is_seeded_with_view_only_permissions(): void
    {
        $this->seed();
        $role = Role::findByName('superadmin', 'web');
        $names = $role->permissions->pluck('name')->sort()->values()->all();
        $this->assertSame([
            'activity.view',
            'assessments.activity.view', 'assessments.ethics.view', 'assessments.posttest.view',
            'assessments.pretest.view', 'assessments.understanding.view', 'attendance.view',
            'criteria.view', 'events.view', 'participants.view', 'results.finalize', 'results.view',
        ], $names);
    }

    public function test_superadmin_can_view_every_read_page_and_activity_log(): void
    {
        $user = $this->superadmin();
        $this->actingAs($user);
        foreach (['/dashboard', '/kegiatan', '/materi', '/peserta', '/absensi', '/pretest', '/posttest', '/keaktifan', '/etika', '/pemahaman', '/perhitungan', '/hasil', '/evaluasi-spearman', '/kriteria', '/log'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_superadmin_cannot_mutate_but_can_finalize(): void
    {
        $user = $this->superadmin();
        $this->actingAs($user);
        $writes = [
            '/kegiatan', '/kegiatan/999999/materi', '/kegiatan/999999/peserta',
            '/input/999999/absensi', '/input/999999/pretest', '/input/999999/posttest',
            '/input/999999/keaktifan', '/input/999999/etika', '/input/999999/pemahaman',
            '/kriteria',
            '/hasil/999999/calculate', '/hasil/999999/unlock',
        ];
        foreach ($writes as $url) {
            $this->post($url)->assertForbidden();
        }
        $this->delete('/kegiatan/999999')->assertForbidden();

        // Finalisasi tetap boleh; event yang tidak ada berhenti di 404, bukan 403.
        $this->post('/hasil/999999/finalize')->assertNotFound();
    }

    public function test_seeder_resyncs_legacy_superadmin_role_to_read_only(): void
    {
        $this->seed();
        $role = Role::findByName('superadmin', 'web');
        foreach (PanelPermissions::ALL as $permission) {
            $role->givePermissionTo($permission);
        }
        $this->assertTrue($role->fresh()->hasPermissionTo('results.calculate'));

        $this->seed();

        $names = $role->fresh()->permissions->pluck('name')->sort()->values()->all();
        $this->assertNotContains('results.calculate', $names);
        $this->assertNotContains('results.unlock', $names);
        $this->assertNotContains('events.manage', $names);
        $this->assertContains('results.finalize', $names);
        $this->assertContains('activity.view', $names);
    }
}
