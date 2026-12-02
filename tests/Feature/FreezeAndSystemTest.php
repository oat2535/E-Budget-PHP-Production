<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class FreezeAndSystemTest extends TestCase
{
    protected function getAdminUser(): User
    {
        $user = new User(['username' => 'admin']);
        $user->is_superuser = true;
        return $user;
    }

    protected function getRegularUser(): User
    {
        $user = new User(['username' => 'test_officer']);
        $user->is_superuser = false;
        return $user;
    }

    public function test_toggle_freeze_by_regular_user_returns_403(): void
    {
        $response = $this->actingAs($this->getRegularUser())->postJson('/system/toggle_freeze', []);
        $response->assertStatus(403);
    }

    public function test_set_active_year_by_regular_user_returns_403(): void
    {
        $response = $this->actingAs($this->getRegularUser())->postJson('/system/set_active_year', ['year' => 2026]);
        $response->assertStatus(403);
    }

    public function test_toggle_freeze_by_admin_succeeds(): void
    {
        Cache::forget('ebudget_system_settings');
        $initialFrozen = (int) SystemSetting::current(true)->is_frozen;

        $response = $this->actingAs($this->getAdminUser())->postJson('/system/toggle_freeze', [
            'message' => 'ปิดงบประมาณเพื่อทดสอบ',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'success']);

        $newFrozen = (int) SystemSetting::current(true)->is_frozen;
        $this->assertNotEquals($initialFrozen, $newFrozen);

        // Toggle back to restore initial state
        $restoreResponse = $this->actingAs($this->getAdminUser())->postJson('/system/toggle_freeze', []);
        $restoreResponse->assertStatus(200);
        $restored = (int) SystemSetting::current(true)->is_frozen;
        $this->assertEquals($initialFrozen, $restored);
    }

    public function test_set_active_year_by_admin_succeeds(): void
    {
        $initialYear = (int) SystemSetting::current(true)->active_budget_year;

        $response = $this->actingAs($this->getAdminUser())->postJson('/system/set_active_year', [
            'year' => 2027,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'success', 'active_budget_year' => 2027]);

        // Restore initial year
        $this->actingAs($this->getAdminUser())->postJson('/system/set_active_year', [
            'year' => $initialYear,
        ]);
        $this->assertEquals($initialYear, (int) SystemSetting::current(true)->active_budget_year);
    }

    public function test_ensure_budget_not_frozen_blocks_regular_user_when_frozen(): void
    {
        // Ensure system is frozen
        $settings = SystemSetting::current(true);
        $originalFrozen = $settings->is_frozen;
        $settings->is_frozen = 1;
        $settings->save();
        Cache::forget('ebudget_system_settings');

        try {
            $payload = [
                [
                    'cost_center_name' => 'CC1',
                    'position_name' => 'Veterinarian',
                    'salary' => 30000,
                    'monthly_data' => [],
                ],
            ];

            $response = $this->actingAs($this->getRegularUser())->postJson('/add', $payload);
            $response->assertStatus(403);
            $response->assertJson(['status' => 'error']);
        } finally {
            // Restore frozen state
            $settings->is_frozen = $originalFrozen;
            $settings->save();
            Cache::forget('ebudget_system_settings');
        }
    }

    protected function getTempUser(string $note = 'it-temp'): User
    {
        $user = new User(['username' => 'test_temp_user']);
        $user->is_superuser = false;
        $user->bank_account_note = $note;
        return $user;
    }

    protected function withFrozenSystem(callable $callback): void
    {
        $settings = SystemSetting::current(true);
        $originalFrozen = $settings->is_frozen;
        $settings->is_frozen = 1;
        $settings->save();
        Cache::forget('ebudget_system_settings');

        try {
            $callback();
        } finally {
            $settings->is_frozen = $originalFrozen;
            $settings->save();
            Cache::forget('ebudget_system_settings');
        }
    }

    public function test_temp_user_can_reach_add_budget_when_frozen(): void
    {
        $this->withFrozenSystem(function () {
            // Passes the freeze middleware and reaches controller validation (same signal as the privileged test).
            $response = $this->actingAs($this->getTempUser('it-temp'))->postJson('/add', []);
            $response->assertStatus(200);
            $response->assertJson(['status' => 'error', 'message' => 'กรุณาเลือก Cost Center']);
        });
    }

    public function test_temp_user_cannot_approve_when_frozen(): void
    {
        $this->withFrozenSystem(function () {
            $response = $this->actingAs($this->getTempUser())->postJson('/api/document/approve/VET/TEST-TEMP-APPROVE', []);
            $response->assertStatus(403);
            $response->assertJson(['status' => 'error']);
        });
    }

    protected function createTempTestVetDocument(string $docNo, string $createEid): \App\Models\VetManpower
    {
        $this->cleanupTempTestVetDocument($docNo);

        return \App\Models\VetManpower::create([
            'document_no' => $docNo,
            'position_name' => 'สัตวแพทย์ทั่วไป',
            'salary' => 300.00,
            'base_branch_id' => 'R2',
            'department_id' => null,
            'cost_center_name' => 'PH (Pet Hospital+Pet Taxi)',
            'create_eid' => $createEid,
            'modify_eid' => $createEid,
            'status' => \App\Models\VetManpower::STATUS_PENDING,
            'budget_year' => 2026,
        ]);
    }

    protected function cleanupTempTestVetDocument(string $docNo): void
    {
        $ids = \App\Models\VetManpower::where('document_no', $docNo)->pluck('id');
        \App\Models\BudgetMonthlyDetail::whereIn('vet_budget_id', $ids)->delete();
        \App\Models\VetManpower::where('document_no', $docNo)->delete();
    }

    public function test_temp_user_can_cancel_own_document_but_not_others_when_frozen(): void
    {
        $ownDoc = 'TEST-TEMP-OWN-001';
        $otherDoc = 'TEST-TEMP-OTHER-001';

        try {
            $this->createTempTestVetDocument($ownDoc, 'test_temp_user');
            $this->createTempTestVetDocument($otherDoc, 'someone_else');

            $this->withFrozenSystem(function () use ($ownDoc, $otherDoc) {
                $temp = $this->getTempUser();

                $other = $this->actingAs($temp)->postJson("/api/document/cancel/VET/{$otherDoc}", ['cancel_reason' => 'test']);
                $other->assertStatus(200);
                $other->assertJson(['status' => 'error', 'message' => 'คุณยกเลิกได้เฉพาะเอกสารที่ตัวเองสร้างเท่านั้น']);

                $own = $this->actingAs($temp)->postJson("/api/document/cancel/VET/{$ownDoc}", ['cancel_reason' => 'test']);
                $own->assertStatus(200);
                $own->assertJson(['status' => 'success']);
            });
        } finally {
            $this->cleanupTempTestVetDocument($ownDoc);
            $this->cleanupTempTestVetDocument($otherDoc);
        }
    }

    public function test_temp_user_can_edit_own_document_but_not_others_when_frozen(): void
    {
        $ownDoc = 'TEST-TEMP-OWN-002';
        $otherDoc = 'TEST-TEMP-OTHER-002';

        try {
            $own = $this->createTempTestVetDocument($ownDoc, 'test_temp_user');
            $other = $this->createTempTestVetDocument($otherDoc, 'someone_else');

            $payloadFor = fn ($item) => [[
                'id' => $item->id,
                'position_name' => 'สัตวแพทย์ทั่วไป',
                'salary' => 300.00,
                'cost_center_name' => 'PH (Pet Hospital+Pet Taxi)',
                'monthly_data' => ['jan' => ['headcount' => 1, 'cost' => 30000]],
            ]];

            $this->withFrozenSystem(function () use ($ownDoc, $otherDoc, $own, $other, $payloadFor) {
                $temp = $this->getTempUser();
                $session = [
                    'branch_info' => [
                        'branches' => ['R2'],
                        'needs_selection' => false,
                        'is_admin' => false,
                        'is_view_only' => false,
                        'bank_account_note' => 'it-temp',
                        'bank_sub_name' => 'R2',
                    ],
                    '_imedx_profile_last_checked' => time(),
                ];

                $denied = $this->withSession($session)->actingAs($temp)
                    ->postJson("/api/document/update/VET/{$otherDoc}", $payloadFor($other));
                $denied->assertStatus(200);
                $denied->assertJson(['status' => 'error', 'message' => 'คุณแก้ไขได้เฉพาะเอกสารที่ตัวเองสร้างเท่านั้น']);

                $ok = $this->withSession($session)->actingAs($temp)
                    ->postJson("/api/document/update/VET/{$ownDoc}", $payloadFor($own));
                $ok->assertStatus(200);
                $ok->assertJson(['status' => 'success']);
            });
        } finally {
            $this->cleanupTempTestVetDocument($ownDoc);
            $this->cleanupTempTestVetDocument($otherDoc);
        }
    }

    public function test_temp_role_matching_is_case_insensitive_substring(): void
    {
        $this->assertTrue(\App\Services\BudgetRoleService::isTempRole('TEMP'));
        $this->assertTrue(\App\Services\BudgetRoleService::isTempRole('it-temp'));
        $this->assertTrue(\App\Services\BudgetRoleService::isTempRole(' BACK-Temp '));
        $this->assertFalse(\App\Services\BudgetRoleService::isTempRole('STAFF'));
        $this->assertFalse(\App\Services\BudgetRoleService::isTempRole(null));
        $this->assertFalse(\App\Services\BudgetRoleService::isPrivilegedUserAccount($this->getTempUser()));
    }

    public function test_user_without_temp_note_is_still_blocked_when_frozen(): void
    {
        $this->withFrozenSystem(function () {
            $response = $this->actingAs($this->getTempUser('STAFF'))->postJson('/add', []);
            $response->assertStatus(403);
            $response->assertJson(['status' => 'error']);
        });
    }

    public function test_ensure_budget_not_frozen_allows_privileged_user_when_frozen(): void
    {
        $settings = SystemSetting::current(true);
        $originalFrozen = $settings->is_frozen;
        $settings->is_frozen = 1;
        $settings->save();
        Cache::forget('ebudget_system_settings');

        try {
            // Privileged user hits /add with invalid payload -> passes middleware and reaches controller validation (returns 200 with error 'กรุณาเลือก Cost Center')
            $response = $this->actingAs($this->getAdminUser())->postJson('/add', []);
            $response->assertStatus(200);
            $response->assertJson(['status' => 'error', 'message' => 'กรุณาเลือก Cost Center']);
        } finally {
            $settings->is_frozen = $originalFrozen;
            $settings->save();
            Cache::forget('ebudget_system_settings');
        }
    }
}
