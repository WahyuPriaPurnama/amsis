<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $EmployeePermissions = [
            'employee.list',
            'employee.view',
            'employee.create',
            'employee.edit',
            'employee.delete',
            'employee-organization.edit',
        ];
        $SubsidiaryPermissions = [
            'subsidiary.list',
            'subsidiary.view',
            'subsidiary.create',
            'subsidiary.edit',
            'subsidiary.delete',
        ];
        $UserPermissions = [
            'user.list',
            'user.view',
            'user.create',
            'user.edit',
            'user.delete',
        ];
        $VehiclePermissions = [
            'vehicle.list',
            'vehicle.view',
            'vehicle.create',
            'vehicle.edit',
            'vehicle.delete',
        ];
        $AssetPermissions = [
            'asset.list',
            'asset.view',
            'asset.create',
            'asset.edit',
            'asset.delete',
        ];
        $RequestOrderPermissions = [
            'request-order.list',
            'request-order.view',
            'request-order.create',
            'request-order.edit',
            'request-order.delete',
            'request-order.receive',

            'request-order.approve-division',
            'request-order.approve-manager',
            'request-order.approve-bod',

            'request-order.unapprove-division',
            'request-order.unapprove-manager',
            'request-order.unapprove-bod',
        ];
        $RequestPaymentPermissions = [
            'request-payment.list',
            'request-payment.view',
            'request-payment.create',
            'request-payment.edit',
            'request-payment.delete',

            'request-payment.approve-manager',
            'request-payment.approve-bod',
            'request-payment.unapprove',
        ];
        $VendorPermissions = [
            'vendor.list',
            'vendor.view',
            'vendor.create',
            'vendor.edit',
            'vendor.delete',
            'vendor.approve',
            'vendor.reject',
            'vendor.review',
            'vendor.update-contract',
        ];
        $attendancePermissions = [
            'attendance.list',
            'attendance.view',
            'attendance.create',
            'attendance.edit',
            'attendance.delete',
        ];
        $leavePermissions = [
            'leave.list',
            'leave.view',
            'leave.create',
            'leave.edit',
            'leave.delete',
            'leave.approve-hrd',
            'leave.approve-bod',
            'leave.reject-hrd',
            'leave.reject-bod',
        ];

        $customPermissions = [
            'custom-permission.list',
            'custom-permission.view',
            'custom-permission.create',
            'custom-permission.edit',
            'custom-permission.delete',
        ];

        $allPermissions = array_values(array_unique(array_merge(
            $SubsidiaryPermissions,
            $UserPermissions,
            $VehiclePermissions,
            $EmployeePermissions,
            $AssetPermissions,
            $RequestOrderPermissions,
            $RequestPaymentPermissions,
            $VendorPermissions,
            $attendancePermissions,
            $leavePermissions,
            $customPermissions
        )));

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach ($allPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        Permission::where('guard_name', 'web')
            ->whereNotIn('name', $allPermissions)
            ->delete();

        Role::findOrCreate('super-admin', 'web')->syncPermissions($allPermissions);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
