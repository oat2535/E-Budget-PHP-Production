<?php

namespace App\Services;

use App\Models\CostCenterMaster;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BudgetRoleService
{
    public const EXECUTIVE_VIEW_ONLY_ROLES = ['CHRO', 'CFO', 'COO'];
    public const DISTRICT_VIEW_ONLY_ROLES = ['DISTRICT MANAGER', 'DIRECTOR'];

    public const GL_ACTUAL_TEMPLATE_BRANCHES = [
        ['AP', 'สาขาอโศกประสานมิตร'],
        ['CA', 'สาขาเชียงใหม่แอร์พอร์ต'],
        ['CE', 'สาขาเซ็นทรัลอีสต์วิลล์'],
        ['CM', 'สาขาเชียงใหม่'],
        ['EC', 'โรงพยาบาลสัตว์ทองหล่อ Ecommerce'],
        ['PK', 'สาขาปิ่นเกล้า'],
        ['PR', 'สาขาประชาชื่น'],
        ['PY', 'สาขาพัทยา'],
        ['R2', 'สาขาพระราม2'],
        ['R5', 'สาขาพระราม5'],
        ['R6', 'สาขาพระราม6'],
        ['R8', 'สาขารามอินทรา'],
        ['R9', 'สาขาพระราม9'],
        ['RS', 'สาขารังสิต'],
        ['RY', 'สาขาระยอง'],
        ['SN', 'สาขาสาทรนราธิวาส'],
        ['SR', 'สาขาศรีนครินทร์'],
        ['SV', 'สาขาสุขุมวิท'],
        ['TN', 'สาขาติวานนท์'],
        ['TP', 'ทองหล่อฉลองภูเก็ต'],
        ['TK', 'ทองหล่อฉลองภูเก็ต สาขาเกาะแก้ว'],
        ['PM', 'สาขาประดิษฐ์มนูธรรม'],
        ['BN', 'สาขาบางนา'],
        ['HO', 'สำนักงานใหญ่'],
    ];

    public const BU_COST_CENTER_NAMES = [
        'Center',
        'PH (Pet Hospital+Pet Taxi)',
        'PC (Pet Wellness+Pet Shop+GM+Pet Pool)',
    ];

    public const DEPT_CODE_TO_COST_CENTER_MAP = [
        'IT' => ['3003'],        // แผนก IT
        'HR' => ['3002'],        // แผนกบุคคล
        'ACC' => ['3001'],       // แผนกบัญชี
        'FIN' => ['3011'],       // แผนกการเงิน
        'PUR' => ['3007'],       // แผนกจัดซื้อ
        'STOCK' => ['3010'],     // แผนกคลังสินค้า
        'IA' => ['3021'],        // Internal Audit
        'PD' => ['3012'],        // แผนก Product and Service Development
        'PSD' => ['3012'],       // แผนก Product and Service Development
        'BD' => ['3016'],        // แผนก Business Development
        'BI' => ['3022'],        // แผนก Business Intelligence
        'BRANDED' => ['3015'],   // แผนก Branded Product
        'LEGAL' => ['3013'],     // แผนก Legal
        'MED' => ['3023'],       // แผนก เครื่องมือแพทย์
        'MKT' => ['3009'],       // แผนกการตลาด
        'ECOM' => ['3014'],      // แผนก E-Commerce
        'ECOMMERCE' => ['3014'], // แผนก E-Commerce
        'VET' => ['3008', '3019'], // แผนกวางแผนและพัฒนาธุรกิจสัตว์แพทย์, แผนกบริหารสัตวแพทย์คลีนิคพิเศษ
        'QCC' => ['3006'],       // แผนกคุณภาพ
        'ADMIN' => ['3005'],     // แผนก Admin
        'MAINT' => ['3004'],     // แผนกซ่อมบำรุง
        'STRAT' => ['3017'],     // แผนกกลยุทธ์
        'STRATEGY' => ['3017'],  // แผนกกลยุทธ์
        'SALE' => ['3018'],      // แผนก Sale and Area
        'SALES' => ['3018'],     // แผนก Sale and Area
        'BU_ADMIN' => ['3020'],  // แผนก บริหาร BU
        'DCXGP' => ['3024'],     // Project DCXGP
    ];

    public static function isAdminRole(?string $bankAccountNote): bool
    {
        if (! $bankAccountNote) {
            return false;
        }
        $note = strtoupper(trim($bankAccountNote));
        return str_ends_with($note, 'ADMIN') || str_contains($note, 'ADMIN');
    }

    public static function isExecutiveRole(?string $bankAccountNote): bool
    {
        if (! $bankAccountNote) {
            return false;
        }
        return in_array(strtoupper(trim($bankAccountNote)), self::EXECUTIVE_VIEW_ONLY_ROLES, true);
    }

    public static function isDistrictRole(?string $bankAccountNote): bool
    {
        if (! $bankAccountNote) {
            return false;
        }
        $note = strtoupper(trim($bankAccountNote));
        return in_array($note, self::DISTRICT_VIEW_ONLY_ROLES, true)
            || str_starts_with($note, 'DISTRICT MANAGER')
            || str_starts_with($note, 'DIRECTOR');
    }

    public static function isViewOnlyRole(?string $bankAccountNote): bool
    {
        return self::isExecutiveRole($bankAccountNote) || self::isDistrictRole($bankAccountNote);
    }

    public static function isManagerRole(?string $bankAccountNote): bool
    {
        if (! $bankAccountNote) {
            return false;
        }
        return str_contains(strtoupper(trim($bankAccountNote)), 'MANAGER');
    }

    /**
     * TEMP role: bank_account_note contains "TEMP" (case-insensitive, equivalent to LIKE '%TEMP%').
     */
    public static function isTempRole(?string $bankAccountNote): bool
    {
        if (! $bankAccountNote) {
            return false;
        }
        return str_contains(strtoupper(trim($bankAccountNote)), 'TEMP');
    }

    /**
     * Users who may add budgets and edit/cancel their own documents while the system is frozen.
     * Does NOT grant privileged (admin) powers such as approve, toggle freeze or all-branch access.
     */
    public static function isFrozenExemptUser(?User $user, ?Request $request = null): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->_is_frozen_exempt_cached !== null) {
            return $user->_is_frozen_exempt_cached;
        }

        $note = null;
        $viewOnly = false;

        if ($request && $request->hasSession()) {
            $branchInfo = $request->session()->get('branch_info');
            if (is_array($branchInfo) && array_key_exists('bank_account_note', $branchInfo)) {
                $note = $branchInfo['bank_account_note'];
                $viewOnly = (bool) ($branchInfo['is_view_only'] ?? false);
            }
        }

        if ($note === null && ! empty($user->bank_account_note)) {
            $note = $user->bank_account_note;
        }

        if ($note === null && trim((string) $user->username) !== '') {
            $info = self::getBranchInfoFromImedx($user->username);
            $note = $info['bank_account_note'] ?? null;
            $viewOnly = (bool) ($info['is_view_only'] ?? false);
        }

        $viewOnly = $viewOnly || self::isViewOnlyRole($note);

        return $user->_is_frozen_exempt_cached = ! $viewOnly && self::isTempRole($note);
    }

    public static function getBranchInfoFromImedx(?string $username): array
    {
        $empty = [
            'branches' => [],
            'needs_selection' => false,
            'department_id' => null,
            'is_manager' => false,
            'is_admin' => false,
            'bank_account_note' => null,
            'bank_sub_name' => null,
            'is_executive_view_only' => false,
            'is_district_view_only' => false,
            'is_view_only' => false,
        ];

        if (! $username) {
            return $empty;
        }

        try {
            $row = DB::connection('pgsql_imedx')->selectOne("
                SELECT emp.bank_sub_name, emp.bank_account_note, bsp.base_site_branch_id
                FROM employee emp
                LEFT JOIN base_service_point bsp ON emp.base_service_point_id = bsp.base_service_point_id
                WHERE LOWER(TRIM(emp.employee_id)) = LOWER(TRIM(?)) AND emp.active = '1'
            ", [$username]);
        } catch (\Throwable $e) {
            Log::error("Error fetching branch info for {$username}: " . $e->getMessage());
            return $empty;
        }

        if (! $row) {
            return $empty;
        }

        $bankSubName = trim((string) ($row->bank_sub_name ?? ''));
        $bankAccountNote = trim((string) ($row->bank_account_note ?? ''));
        $fallbackBranchId = $row->base_site_branch_id ? trim((string) $row->base_site_branch_id) : null;

        if ($bankSubName === '' || $bankAccountNote === '') {
            return $empty;
        }

        $subNameUpper = strtoupper($bankSubName);
        $isAdmin = self::isAdminRole($bankAccountNote);
        $isManager = str_contains(strtoupper($bankAccountNote), 'MANAGER');
        $isExecutive = self::isExecutiveRole($bankAccountNote);
        $isDistrict = self::isDistrictRole($bankAccountNote);
        $isViewOnly = ($isExecutive || $isDistrict) && ! $isAdmin;

        if (str_contains($subNameUpper, 'BACK')) {
            $validBranchIds = [];
            foreach (self::GL_ACTUAL_TEMPLATE_BRANCHES as [$code, $name]) {
                if ($code !== 'HO') {
                    $validBranchIds[strtoupper($code)] = true;
                }
            }

            try {
                $subBranches = DB::connection('pgsql')->select("SELECT sub_branch_id FROM base_sub_branch");
                foreach ($subBranches as $sb) {
                    $id = strtoupper(trim((string) ($sb->sub_branch_id ?? '')));
                    if ($id !== '' && $id !== 'HO') {
                        $validBranchIds[$id] = true;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Error fetching base_sub_branch for BACK user: " . $e->getMessage());
            }

            try {
                $siteBranches = DB::connection('pgsql_imedx')->select("SELECT base_site_branch_id FROM base_site_branch");
                foreach ($siteBranches as $sb) {
                    $id = strtoupper(trim((string) ($sb->base_site_branch_id ?? '')));
                    if ($id !== '') {
                        $validBranchIds[$id] = true;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Error fetching base_site_branch for BACK user: " . $e->getMessage());
            }

            $rawTokens = array_filter(array_map('trim', explode(',', $bankSubName)));
            $branchCodes = [];
            $deptTokens = [];

            foreach ($rawTokens as $token) {
                $tokenUpper = strtoupper($token);
                $marker = strpos($tokenUpper, 'BACK-');
                if ($marker !== false) {
                    $deptPart = trim(substr($token, $marker + strlen('BACK-')));
                    if ($deptPart !== '') {
                        $deptTokens[] = $deptPart;
                    }
                } elseif ($tokenUpper === 'BACK') {
                    continue;
                } elseif ($tokenUpper === 'HO' || isset($validBranchIds[$tokenUpper])) {
                    if (! in_array($tokenUpper, $branchCodes, true)) {
                        $branchCodes[] = $tokenUpper;
                    }
                } else {
                    $deptTokens[] = $token;
                }
            }

            $departmentId = ! empty($deptTokens) ? implode(',', $deptTokens) : null;

            if (! empty($branchCodes)) {
                $branches = $branchCodes;
                if (! in_array('HO', $branches, true)) {
                    $branches[] = 'HO';
                }
                return [
                    'branches' => $branches,
                    'needs_selection' => count($branches) > 1,
                    'department_id' => $departmentId,
                    'is_manager' => $isManager,
                    'is_admin' => $isAdmin,
                    'bank_account_note' => $bankAccountNote,
                    'bank_sub_name' => $bankSubName,
                    'is_executive_view_only' => $isExecutive,
                    'is_district_view_only' => $isDistrict,
                    'is_view_only' => $isViewOnly,
                ];
            }

            return [
                'branches' => ['HO'],
                'needs_selection' => false,
                'department_id' => $departmentId,
                'is_manager' => $isManager,
                'is_admin' => $isAdmin,
                'bank_account_note' => $bankAccountNote,
                'bank_sub_name' => $bankSubName,
                'is_executive_view_only' => $isExecutive,
                'is_district_view_only' => $isDistrict,
                'is_view_only' => $isViewOnly,
            ];
        }

        if ($bankSubName !== '') {
            $branches = array_values(array_filter(array_map(fn($b) => strtoupper(trim($b)), explode(',', $bankSubName))));
            if (! empty($branches)) {
                return [
                    'branches' => $branches,
                    'needs_selection' => count($branches) > 1,
                    'department_id' => null,
                    'is_manager' => $isManager,
                    'is_admin' => $isAdmin,
                    'bank_account_note' => $bankAccountNote,
                    'bank_sub_name' => $bankSubName,
                    'is_executive_view_only' => $isExecutive,
                    'is_district_view_only' => $isDistrict,
                    'is_view_only' => $isViewOnly,
                ];
            }
        }

        if ($fallbackBranchId) {
            return [
                'branches' => [$fallbackBranchId],
                'needs_selection' => false,
                'department_id' => null,
                'is_manager' => $isManager,
                'is_admin' => $isAdmin,
                'bank_account_note' => $bankAccountNote,
                'bank_sub_name' => $bankSubName,
                'is_executive_view_only' => $isExecutive,
                'is_district_view_only' => $isDistrict,
                'is_view_only' => $isViewOnly,
            ];
        }

        return $empty;
    }

    public static function isPrivilegedUserAccount(?User $user, ?Request $request = null): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->_is_admin_cached !== null) {
            return $user->_is_admin_cached;
        }

        if ($request && $request->hasSession()) {
            $branchInfo = $request->session()->get('branch_info');
            if (is_array($branchInfo) && isset($branchInfo['is_admin'])) {
                $isAdmin = (bool) $branchInfo['is_admin'];
                $user->_is_admin_cached = $isAdmin;
                return $isAdmin;
            }
        }

        if (! empty($user->bank_account_note)) {
            $isAdmin = self::isAdminRole($user->bank_account_note);
            $user->_is_admin_cached = $isAdmin;
            return $isAdmin;
        }

        $rawUsername = strtolower(trim((string) $user->username));
        if ($user->is_superuser || $rawUsername === 'admin') {
            if ($rawUsername === 'admin' || $rawUsername === '') {
                $user->_is_admin_cached = true;
                return true;
            }

            $info = self::getBranchInfoFromImedx($user->username);
            if (! empty($info['branches']) || ! empty($info['bank_account_note'])) {
                $isAdmin = (bool) ($info['is_admin'] ?? false);
                $user->_is_admin_cached = $isAdmin;
                return $isAdmin;
            }
            return true;
        }

        if ($rawUsername === '') {
            return false;
        }

        $info = self::getBranchInfoFromImedx($user->username);
        $isAdmin = (bool) ($info['is_admin'] ?? false);
        $user->_is_admin_cached = $isAdmin;
        return $isAdmin;
    }

    public static function isExecutiveViewOnlyUser(?Request $request): bool
    {
        if (! $request || ! $request->user()) {
            return false;
        }
        if (self::isPrivilegedUserAccount($request->user(), $request)) {
            return false;
        }
        $info = $request->session()->get('branch_info') ?? self::getBranchInfoFromImedx($request->user()->username);
        return (bool) ($info['is_executive_view_only'] ?? false);
    }

    public static function isDistrictViewOnlyUser(?Request $request): bool
    {
        if (! $request || ! $request->user()) {
            return false;
        }
        if (self::isPrivilegedUserAccount($request->user(), $request)) {
            return false;
        }
        $info = $request->session()->get('branch_info') ?? self::getBranchInfoFromImedx($request->user()->username);
        return (bool) ($info['is_district_view_only'] ?? false);
    }

    public static function isViewOnlyUser(?Request $request): bool
    {
        if (! $request || ! $request->user()) {
            return false;
        }
        if (self::isPrivilegedUserAccount($request->user(), $request)) {
            return false;
        }
        $info = $request->session()->get('branch_info') ?? self::getBranchInfoFromImedx($request->user()->username);
        return (bool) ($info['is_view_only'] ?? false);
    }

    public static function canAccessGlActualTemplate(?Request $request): bool
    {
        if (! $request || ! $request->user()) {
            return false;
        }
        return self::isPrivilegedUserAccount($request->user(), $request);
    }

    public static function canAccessDashboard(?Request $request): bool
    {
        if (! $request || ! $request->user()) {
            return false;
        }

        $user = $request->user();
        $info = $request->session()->get('branch_info') ?? self::getBranchInfoFromImedx($user->username);

        if (self::isPrivilegedUserAccount($user, $request)) {
            return true;
        }

        if (empty($info)) {
            return false;
        }

        if (! empty($info['is_district_view_only']) || ! empty($info['is_manager']) || ! empty($info['is_executive_view_only'])) {
            return true;
        }

        return false;
    }

    public static function getBranchInfo(Request $request): array
    {
        if ($request->session()->has('branch_info')) {
            return $request->session()->get('branch_info');
        }
        $info = self::getBranchInfoFromImedx($request->user()?->username);
        $request->session()->put('branch_info', $info);
        return $info;
    }

    public static function applyDocumentVisibilityFilter($query, Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return $query->whereRaw('1=0');
        }
        if (self::isPrivilegedUserAccount($user, $request)) {
            return $query;
        }
        if (self::isExecutiveViewOnlyUser($request)) {
            return $query;
        }
        if (self::isDistrictViewOnlyUser($request)) {
            $info = self::getBranchInfo($request);
            $rawBranches = $info['branches'] ?? [];
            $branches = array_filter(array_map('strtoupper', array_map('trim', $rawBranches)));
            return $query->whereIn('base_branch_id', $branches);
        }
        return $query->where('create_eid', $user->username);
    }

    public static function getBranchSelectionContext(Request $request, ?array $allBranches = null): array
    {
        $info = self::getBranchInfo($request);
        $user = $request->user();
        if ($user && self::isPrivilegedUserAccount($user, $request)) {
            $allBranches ??= DashboardService::getAllBranches();
            $options = [];
            foreach ($allBranches as $b) {
                $options[] = ['code' => $b['code'], 'name' => $b['name']];
            }
            $hasHo = false;
            foreach ($options as $o) {
                if (strtoupper(trim((string) $o['code'])) === 'HO') {
                    $hasHo = true;
                    break;
                }
            }
            if (! $hasHo) {
                array_unshift($options, ['code' => 'HO', 'name' => 'สำนักงานใหญ่ (HO)']);
            }
            return [
                'needs_branch_selection' => true,
                'branch_options_json' => $options,
            ];
        }

        if (empty($info['needs_selection'])) {
            return [
                'needs_branch_selection' => false,
                'branch_options_json' => [],
            ];
        }

        $allBranches ??= DashboardService::getAllBranches();
        $branchNameMap = [];
        foreach ($allBranches as $b) {
            $branchNameMap[strtoupper(trim((string) $b['code']))] = $b['name'];
        }

        $options = [];
        foreach ($info['branches'] ?? [] as $code) {
            $normalizedCode = strtoupper(trim((string) $code));
            $options[] = [
                'code' => $code,
                'name' => $branchNameMap[$normalizedCode] ?? $code,
            ];
        }

        return [
            'needs_branch_selection' => true,
            'branch_options_json' => $options,
        ];
    }

    /**
     * Resolves canonical department_id for a document based on creator's iMedX bank_sub_name and doc_type.
     * Business rules:
     * 1. VET Manpower is strictly hospital/branch veterinarian doctors - NEVER has department_id (always null).
     * 2. Only users whose iMedX bank_sub_name starts with or contains 'BACK-' (back-office departments) have department_id.
     * 3. Branch employees (e.g. R2, R6, RY, etc.) must NEVER have department_id (always null).
     */
    public static function resolveDepartmentForCreator(?string $creatorUsername, ?string $docType = null, ?string $branchCode = null): ?string
    {
        $normalizedType = strtoupper(trim((string) $docType));
        if ($normalizedType === 'VET' || $normalizedType === 'VET MANPOWER') {
            return null;
        }

        if (! $creatorUsername) {
            return null;
        }

        $info = self::getBranchInfoFromImedx($creatorUsername);
        $bankSubName = (string) ($info['bank_sub_name'] ?? '');

        if (! str_contains(strtoupper($bankSubName), 'BACK')) {
            return null;
        }

        return $info['department_id'] ?? null;
    }

    public static function resolveBranchForCreate(Request $request, array $data, ?string $docType = null): array
    {
        $info = self::getBranchInfo($request);
        $branches = $info['branches'] ?? [];
        $user = $request->user();
        $deptId = self::resolveDepartmentForCreator($user?->username, $docType);

        if ($user && self::isPrivilegedUserAccount($user, $request)) {
            $chosen = ! empty($data[0]['branch_code']) ? trim($data[0]['branch_code']) : null;
            if ($chosen) {
                // If privileged user creates document for a hospital branch (not HO) for manpower, deptId must be null
                if ($chosen !== 'HO' && in_array(strtoupper((string) $docType), ['VET', 'VET MANPOWER', 'NON VET', 'NON VET MANPOWER', 'POSITION ADJUSTMENT'], true)) {
                    $deptId = null;
                }
                return [$chosen, $deptId];
            }
            if (! empty($branches)) {
                return [$branches[0], $deptId];
            }
            return ['HO', $deptId];
        }

        if (empty($branches)) {
            return [null, $deptId];
        }

        if (count($branches) === 1) {
            return [$branches[0], $deptId];
        }

        $chosen = ! empty($data[0]['branch_code']) ? trim($data[0]['branch_code']) : null;
        $validBranches = array_map('strtoupper', $branches);
        if ($chosen && in_array(strtoupper($chosen), $validBranches, true)) {
            return [$chosen, $deptId];
        }

        return [$branches[0], $deptId];
    }

    public static function resolveBranchForUpdate(Request $request, array $data, ?string $currentBranchId): ?string
    {
        $info = self::getBranchInfo($request);
        $branches = $info['branches'] ?? [];
        $user = $request->user();

        if ($user && self::isPrivilegedUserAccount($user, $request)) {
            $chosen = ! empty($data[0]['branch_code']) ? trim($data[0]['branch_code']) : null;
            if ($chosen) {
                return $chosen;
            }
            return $currentBranchId;
        }

        if (count($branches) > 1) {
            $chosen = ! empty($data[0]['branch_code']) ? trim($data[0]['branch_code']) : null;
            $validBranches = array_map('strtoupper', $branches);
            if ($chosen && in_array(strtoupper($chosen), $validBranches, true)) {
                return $chosen;
            }
        }

        return $currentBranchId;
    }

    public static function resolveAllowedCostCenters(?User $user, ?string $bankAccountNote = null, ?string $bankSubName = null): array
    {
        if (! $user) {
            return [];
        }

        // 1. Executive & Admins (COO, CFO, CHRO, ADMIN, IT-ADMIN, is_superuser, is_admin) see all cost centers
        if ($user->is_superuser || $user->is_admin || self::isAdminRole($bankAccountNote) || self::isExecutiveRole($bankAccountNote)) {
            return CostCenterMaster::orderBy('cost_center_code')->get()->map(function ($c) {
                return ['code' => $c->cost_center_code, 'name' => $c->cost_center_name];
            })->toArray();
        }

        $allMasters = CostCenterMaster::orderBy('cost_center_code')->get();
        $subUpper = strtoupper(trim((string) $bankSubName));

        // 2. Branch only (no BACK- in bank_sub_name, e.g. R8,R5 or RY or AP,PR) -> show PC, PH, Center
        if (! str_contains($subUpper, 'BACK')) {
            return $allMasters->filter(function ($c) {
                return in_array($c->cost_center_name, self::BU_COST_CENTER_NAMES, true);
            })->values()->map(function ($c) {
                return ['code' => $c->cost_center_code, 'name' => $c->cost_center_name];
            })->toArray();
        }

        // 3. Back Office (contains BACK-)
        $rawTokens = array_filter(array_map('trim', explode(',', (string) $bankSubName)));
        $matchedCodes = [];
        $includeBu = false;

        $validBranchIds = [];
        foreach (DashboardService::getAllBranches() as $b) {
            $code = strtoupper(trim((string) ($b['code'] ?? '')));
            if ($code !== '') {
                $validBranchIds[$code] = true;
            }
        }

        foreach ($rawTokens as $rawToken) {
            $token = strtoupper(trim($rawToken));
            if (str_starts_with($token, 'BACK-')) {
                $token = trim(substr($token, strlen('BACK-')));
            }

            if ($token === '' || $token === 'BACK') {
                continue;
            }

            if ($token === 'ALL') {
                return $allMasters->map(function ($c) {
                    return ['code' => $c->cost_center_code, 'name' => $c->cost_center_name];
                })->toArray();
            }

            if ($token === 'PC' || $token === 'PH' || $token === 'CENTER' || $token === 'BU') {
                $includeBu = true;
                continue;
            }

            // If token is a branch code (e.g. R9, R2, HO) and user also has BACK- office
            if (isset($validBranchIds[$token])) {
                $includeBu = true;
                continue;
            }

            // Map department token to cost center codes
            if (isset(self::DEPT_CODE_TO_COST_CENTER_MAP[$token])) {
                foreach (self::DEPT_CODE_TO_COST_CENTER_MAP[$token] as $ccCode) {
                    $matchedCodes[$ccCode] = true;
                }
            } else {
                // Fuzzy match against cost center names/descriptions
                foreach ($allMasters as $m) {
                    $mNameUpper = strtoupper($m->cost_center_name);
                    $mDescUpper = strtoupper((string) $m->description);
                    if (str_contains($mNameUpper, $token) || str_contains($mDescUpper, $token)) {
                        $matchedCodes[$m->cost_center_code] = true;
                    }
                }
            }
        }

        if ($includeBu) {
            foreach ($allMasters as $m) {
                if (in_array($m->cost_center_name, self::BU_COST_CENTER_NAMES, true)) {
                    $matchedCodes[$m->cost_center_code] = true;
                }
            }
        }

        if (empty($matchedCodes)) {
            // Fallback to BU cost centers
            return $allMasters->filter(function ($c) {
                return in_array($c->cost_center_name, self::BU_COST_CENTER_NAMES, true);
            })->values()->map(function ($c) {
                return ['code' => $c->cost_center_code, 'name' => $c->cost_center_name];
            })->toArray();
        }

        return $allMasters->filter(function ($c) use ($matchedCodes) {
            return isset($matchedCodes[$c->cost_center_code]);
        })->values()->map(function ($c) {
            return ['code' => $c->cost_center_code, 'name' => $c->cost_center_name];
        })->toArray();
    }

    public static function getAllowedCostCentersForDashboard(Request $request): array
    {
        $user = $request->user();
        if (! $user) {
            return [];
        }

        $info = self::getBranchInfo($request);
        $bankAccountNote = $info['bank_account_note'] ?? $user->bank_account_note ?? null;
        $bankSubName = $info['bank_sub_name'] ?? null;

        return self::resolveAllowedCostCenters($user, $bankAccountNote, $bankSubName);
    }
}
