<?php

namespace App\Support;

use App\Enums\Role;

/**
 * Every permission the API checks, and the default grant per role.
 *
 * Derived from the role checks in the Node controllers: each route there was
 * gated by `req.user.role === "<Role>"`. SuperAdmin is new: it holds every
 * Admin permission plus admin-account and permission management.
 */
final class Permissions
{
    public const ALL = [
        // Shared
        'profile.view' => 'View own profile',
        'password.manage' => 'Set or change own password (OTP verified)',
        'security.manage' => 'Manage own sign-in security: password, two-factor authentication, passkeys',

        // Admin area
        'dashboard.admin' => 'View the admin dashboard',
        'maintenance.manage' => 'Enable/disable maintenance mode',
        'routes.manage' => 'Create, edit and delete master routes',
        'zones.manage' => 'Create, edit and delete zones',
        'sub-admins.manage' => 'Onboard, edit, enable, disable and delete SubAdmins',
        'users.view-all' => 'List every supervisor and vendor (tree formation)',
        'team.onboard-any' => 'Onboard vendors and supervisors for any SubAdmin (form or CSV/Excel import)',
        'issued-assets.manage' => 'Issue assets to SubAdmins and edit issued quantities',
        'fixed-inventory.manage' => 'Upload and issue fixed inventory to SubAdmins',
        'history.view-all' => 'View the full audit history',
        'queue.manage' => 'See background jobs and scheduled tasks; retry or delete jobs',

        // Super Admin only
        'admins.manage' => 'Create, update, enable and disable Admin accounts',
        'permissions.manage' => 'Change which permissions each role holds',
        'login-settings.manage' => 'Enable/disable sign-in methods (password, OTP, passkeys, 2FA) and pick the default',
        'logs.view' => 'Read the system logs',
        'vendors.enable-all' => 'Enable every disabled vendor at once',

        // SubAdmin area
        'dashboard.sub-admin' => 'View the SubAdmin dashboard',
        'vendors.manage' => 'Onboard, edit, enable, disable and delete vendors (SubAdmin: own)',
        'supervisors.manage' => 'Onboard, edit, enable, disable and delete supervisors (SubAdmin: own)',
        'routes.view' => 'View the master route list and assigned routes',
        'milk-reports.manage' => 'Upload, enter, edit and delete milk reports',
        'sales-reports.manage' => 'Upload, enter, edit and delete sales reports',
        'assets-reports.manage' => 'Record and upload assets handed to VLCs',
        'issued-assets.view-own' => 'View assets issued to self and their usage',
        'fixed-inventory.use' => 'View and consume own fixed inventory',
        'milk-van-timetable.manage' => 'Upload and edit own milk van timetable',
        'history.view-own' => 'View history of own actions and resources',

        // Supervisor area
        'dashboard.supervisor' => 'View the supervisor dashboard',
        'supervisor.vendors.view' => 'List vendors on assigned routes',
        'supervisor.reports.view' => 'View milk, sales and asset reports of assigned vendors',

        // Vendor (mobile/API)
        'vendor.profile.view' => 'View own vendor profile',
        'vendor.reports.view' => 'View own milk, sales and issued asset reports',
    ];

    private const ADMIN = [
        'profile.view', 'password.manage', 'security.manage', 'dashboard.admin', 'maintenance.manage',
        'routes.manage', 'zones.manage', 'sub-admins.manage', 'users.view-all', 'team.onboard-any', 'issued-assets.manage',
        'fixed-inventory.manage', 'history.view-all', 'queue.manage',
        // The Sub Admin sections, for any Sub Admin.
        'vendors.manage', 'supervisors.manage', 'routes.view', 'milk-reports.manage', 'sales-reports.manage',
        'assets-reports.manage', 'issued-assets.view-own', 'fixed-inventory.use', 'milk-van-timetable.manage',
    ];

    /** @return array<string, list<string>> role => permissions */
    public static function defaults(): array
    {
        return [
            Role::SuperAdmin->value => array_keys(self::ALL),
            Role::Admin->value => self::ADMIN,
            Role::SubAdmin->value => [
                'profile.view', 'password.manage', 'security.manage', 'dashboard.sub-admin', 'vendors.manage',
                'supervisors.manage', 'routes.view', 'milk-reports.manage', 'sales-reports.manage',
                'assets-reports.manage', 'issued-assets.view-own', 'fixed-inventory.use',
                'milk-van-timetable.manage', 'history.view-own',
            ],
            Role::Supervisor->value => [
                'profile.view', 'security.manage', 'dashboard.supervisor', 'supervisor.vendors.view', 'supervisor.reports.view',
            ],
            Role::Vendor->value => [
                'profile.view', 'vendor.profile.view', 'vendor.reports.view',
            ],
        ];
    }

    /**
     * Permissions that must never be removed from SuperAdmin, so the
     * permission screen cannot lock everyone out.
     *
     * @return list<string>
     */
    public static function locked(): array
    {
        return ['admins.manage', 'permissions.manage', 'login-settings.manage'];
    }
}
