<?php

namespace Database\Seeders;

use App\Enums\PowerProReportType;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class PowerProAccessSeeder extends Seeder
{
    /**
     * Pastikan departemen target untuk laporan Power Pro (DRR -> FIN, RS -> FO)
     * aktif dan akun demo untuk pengujian RBAC tersedia di lingkungan lokal/testing.
     */
    public function run(): void
    {
        $codes = array_values(array_unique(array_map(
            fn (PowerProReportType $type): string => $type->departmentCode(),
            PowerProReportType::cases()
        )));

        Department::query()
            ->whereIn('code', $codes)
            ->update(['is_active' => true]);

        if (! app()->environment('local', 'testing')) {
            return;
        }

        $departments = Department::query()->whereIn('code', $codes)->get()->keyBy('code');
        $password = Hash::make('password');

        if ($departments->has('FIN')) {
            User::firstOrCreate(['email' => 'staff.fin@swissbel.local'], [
                'name' => 'Maya Anggraini',
                'password' => $password,
                'role' => User::ROLE_STAFF,
                'department_id' => $departments['FIN']->id,
                'is_active' => true,
                'locale' => 'id',
            ]);

            User::firstOrCreate(['email' => 'hod.fin@swissbel.local'], [
                'name' => 'Hendra Wijaya',
                'password' => $password,
                'role' => User::ROLE_HOD,
                'department_id' => $departments['FIN']->id,
                'is_active' => true,
                'locale' => 'id',
            ]);
        }

        if ($departments->has('FO')) {
            User::firstOrCreate(['email' => 'staff.fo@swissbel.local'], [
                'name' => 'Fajar Nugroho',
                'password' => $password,
                'role' => User::ROLE_STAFF,
                'department_id' => $departments['FO']->id,
                'is_active' => true,
                'locale' => 'id',
            ]);

            User::firstOrCreate(['email' => 'hod.fo@swissbel.local'], [
                'name' => 'Dewi Lestari',
                'password' => $password,
                'role' => User::ROLE_HOD,
                'department_id' => $departments['FO']->id,
                'is_active' => true,
                'locale' => 'id',
            ]);
        }
    }
}
