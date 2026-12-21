<?php

use App\Http\Controllers\Api\Admin;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\HistoryController;
use App\Http\Controllers\Api\LoginController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\RecordStateController;
use App\Http\Controllers\Api\SecurityController;
use App\Http\Controllers\Api\SubAdmin;
use App\Http\Controllers\Api\SuperAdmin;
use App\Http\Controllers\Api\Supervisor\SupervisorPortalController;
use App\Http\Controllers\Api\Vendor\VendorPortalController;
use App\Services\RecordStateService;
use Illuminate\Support\Facades\Route;

/*
| Paths match the Node API (see API_MAPPING.md). Every authenticated route
| requires a Sanctum Bearer token, an active account, and a permission;
| record ownership is enforced by policies and query scopes.
*/

Route::get('/', fn () => response()->json(['message' => 'DholpurFresh API']));

Route::prefix('auth')->group(function () {
    Route::middleware('throttle:otp')->group(function () {
        Route::post('signin', [AuthController::class, 'signin']);
        Route::post('verify-account', [AuthController::class, 'verifyAccount']);
        Route::post('vendor-supervisor-signin', [AuthController::class, 'vendorSupervisorSignin']);
        Route::post('vendor-supervisor-verify-account', [AuthController::class, 'vendorSupervisorVerifyAccount']);
        Route::post('signin-password', [LoginController::class, 'password']);
        Route::post('two-factor-challenge', [LoginController::class, 'twoFactorChallenge']);
        Route::post('forgot-password', [LoginController::class, 'forgotPassword']);
        Route::post('reset-password', [LoginController::class, 'resetPassword']);
    });

    // Web panels: password, passkey and two-factor sign-in.
    Route::get('login-options', [LoginController::class, 'options']);
    Route::middleware('throttle:login')->group(function () {
        Route::post('passkey/options', [LoginController::class, 'passkeyOptions']);
        Route::post('passkey/signin', [LoginController::class, 'passkey']);
    });

    Route::middleware(['auth:sanctum', 'active', 'log.access'])->group(function () {
        Route::post('/', [AuthController::class, 'check']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::middleware(['throttle:sensitive', 'permission:password.manage'])->group(function () {
            Route::post('verify-password', [AuthController::class, 'verifyPassword']);
        });
        Route::middleware(['throttle:sensitive', 'permission:password.manage|security.manage'])->group(function () {
            Route::post('send-set-password-otp', [AuthController::class, 'sendSetPasswordOtp']);
            Route::post('set-or-update-password', [AuthController::class, 'setOrUpdatePassword']);
        });

        // My Profile -> Security: own two-factor authentication and passkeys.
        Route::prefix('security')->middleware('permission:security.manage')->group(function () {
            Route::get('/', [SecurityController::class, 'show']);
            Route::middleware('throttle:sensitive')->group(function () {
                Route::post('two-factor', [SecurityController::class, 'startTwoFactor']);
                Route::post('two-factor/confirm', [SecurityController::class, 'confirmTwoFactor']);
                Route::post('two-factor/recovery-codes', [SecurityController::class, 'regenerateRecoveryCodes']);
                Route::delete('two-factor', [SecurityController::class, 'disableTwoFactor']);
                Route::post('passkeys/options', [SecurityController::class, 'passkeyOptions']);
                Route::post('passkeys', [SecurityController::class, 'storePasskey']);
                Route::delete('passkeys/{id}', [SecurityController::class, 'destroyPasskey'])->whereNumber('id');
            });
        });
    });
});

Route::middleware(['auth:sanctum', 'active', 'log.access', 'throttle:api'])->group(function () {

    // ---------------------------------------------------------------- Admin
    Route::prefix('admin')->group(function () {
        Route::get('get-profile-details', ProfileController::class)->middleware('permission:profile.view');
        Route::get('get-dashboard-details', Admin\DashboardController::class)->middleware('permission:dashboard.admin');

        Route::middleware('permission:maintenance.manage')->group(function () {
            Route::post('enable-maintenance-mode', [Admin\MaintenanceController::class, 'enable']);
            Route::post('disable-maintenance-mode', [Admin\MaintenanceController::class, 'disable']);
            Route::get('get-maintenance-status', [Admin\MaintenanceController::class, 'status']);
        });

        Route::middleware('permission:routes.manage')->group(function () {
            Route::get('get-all-routes', [Admin\RouteController::class, 'index']);
            Route::post('add-route', [Admin\RouteController::class, 'store']);
            Route::put('edit-route/{route}', [Admin\RouteController::class, 'update']);
            Route::delete('delete-route/{route}', [Admin\RouteController::class, 'destroy']);
        });

        // Also needed by the Sub Admin form, to pick zones.
        Route::get('get-all-zones', [Admin\ZoneController::class, 'index'])->middleware('permission:zones.manage|sub-admins.manage');
        Route::middleware('permission:zones.manage')->group(function () {
            Route::post('add-zone', [Admin\ZoneController::class, 'store']);
            Route::put('edit-zone/{zone}', [Admin\ZoneController::class, 'update']);
            Route::delete('delete-zone/{zone}', [Admin\ZoneController::class, 'destroy']);
        });

        Route::middleware('permission:sub-admins.manage')->group(function () {
            Route::get('get-all-sub-admins', [Admin\UserDirectoryController::class, 'subAdmins']);
            Route::post('onboard-sub-admin', [Admin\UserDirectoryController::class, 'onboardSubAdmin']);
            Route::post('import-sub-admins', [Admin\UserDirectoryController::class, 'importSubAdmins']);
            Route::put('update-sub-admin/{user}', [Admin\UserDirectoryController::class, 'updateSubAdmin']);
        });

        Route::middleware('permission:team.onboard-any')->group(function () {
            Route::get('team-onboarding-options', [Admin\TeamOnboardingController::class, 'options']);
            Route::post('onboard-vendor', [Admin\TeamOnboardingController::class, 'onboardVendor']);
            Route::post('onboard-supervisor', [Admin\TeamOnboardingController::class, 'onboardSupervisor']);
            Route::post('import-vendors', [Admin\TeamOnboardingController::class, 'importVendors']);
            Route::post('import-supervisors', [Admin\TeamOnboardingController::class, 'importSupervisors']);
        });

        Route::middleware('permission:users.view-all')->group(function () {
            Route::get('get-all-supervisors', [Admin\UserDirectoryController::class, 'supervisors']);
            Route::get('get-all-vendors', [Admin\UserDirectoryController::class, 'vendors']);
        });

        Route::middleware('permission:issued-assets.manage')->group(function () {
            Route::get('get-issued-assets-report', [Admin\IssuedAssetController::class, 'show']);
            Route::get('get-all-issued-assets-report', [Admin\IssuedAssetController::class, 'index']);
            Route::post('add-issued-assets', [Admin\IssuedAssetController::class, 'store']);
            Route::post('update-issued-assets', [Admin\IssuedAssetController::class, 'update']);
        });

        Route::middleware('permission:queue.manage')->prefix('queue')->group(function () {
            Route::get('/', [Admin\QueueController::class, 'index']);
            Route::delete('jobs', [Admin\QueueController::class, 'clear']);
            Route::delete('jobs/{id}', [Admin\QueueController::class, 'destroy'])->whereNumber('id');
            Route::post('failed/retry-all', [Admin\QueueController::class, 'retryAll']);
            Route::post('failed/{uuid}/retry', [Admin\QueueController::class, 'retry'])->whereUuid('uuid');
            Route::delete('failed/{uuid}', [Admin\QueueController::class, 'forget'])->whereUuid('uuid');
        });

        Route::middleware('permission:fixed-inventory.manage')->group(function () {
            Route::get('fixed-inventory', [Admin\FixedInventoryController::class, 'show']);
            Route::post('fixed-inventory', [Admin\FixedInventoryController::class, 'issue']);
            Route::post('fixed-inventory/upload', [Admin\FixedInventoryController::class, 'upload']);
        });

        Route::get('history', HistoryController::class)->middleware('permission:history.view-all');
    });

    // ---------------------------------------------------------- Super Admin
    Route::prefix('super-admin')->group(function () {
        Route::middleware('permission:admins.manage')->group(function () {
            Route::get('admins', [SuperAdmin\AdminAccountController::class, 'index']);
            Route::post('admins', [SuperAdmin\AdminAccountController::class, 'store']);
            Route::post('admins/import', [SuperAdmin\AdminAccountController::class, 'import']);
            Route::put('admins/{user}', [SuperAdmin\AdminAccountController::class, 'update']);
            Route::patch('admins/{user}/enable-disable', [SuperAdmin\AdminAccountController::class, 'toggle']);
        });
        Route::middleware('permission:permissions.manage')->group(function () {
            Route::get('roles', [SuperAdmin\RolePermissionController::class, 'index']);
            Route::put('roles/{role}', [SuperAdmin\RolePermissionController::class, 'update']);
        });
        Route::post('vendors/enable-all', [SuperAdmin\VendorController::class, 'enableAll'])->middleware('permission:vendors.enable-all');
        Route::middleware('permission:logs.view')->group(function () {
            Route::get('logs', [SuperAdmin\SystemLogController::class, 'index']);
            Route::get('logs/entries', [SuperAdmin\SystemLogController::class, 'entries']);
        });
        Route::middleware('permission:login-settings.manage')->group(function () {
            Route::get('login-settings', [SuperAdmin\LoginSettingController::class, 'show']);
            Route::put('login-settings', [SuperAdmin\LoginSettingController::class, 'update']);
        });
    });

    // ----------------------------- Enable/disable, delete, restore (all sections)
    Route::prefix('records')->middleware('maintenance.block')->group(function () {
        foreach (RecordStateService::TYPES as $type => [$permission]) {
            Route::middleware("permission:{$permission}")->group(function () use ($type) {
                Route::patch("{$type}/{id}/enable-disable", [RecordStateController::class, 'toggle'])->whereNumber('id')->defaults('type', $type);
                Route::patch("{$type}/{id}/restore", [RecordStateController::class, 'restore'])->whereNumber('id')->defaults('type', $type);
                Route::delete("{$type}/{id}", [RecordStateController::class, 'destroy'])->whereNumber('id')->defaults('type', $type);
            });
        }
    });

    // SubAdmin area. Admins use the same endpoints for the Sub Admin named in X-Sub-Admin-Id.
    Route::prefix('sub-admin')->middleware(['maintenance.block', 'sub-admin.resolve'])->group(function () {
        Route::get('get-profile-details', ProfileController::class)->middleware('permission:profile.view');

        Route::middleware(['throttle:sensitive', 'permission:password.manage'])->group(function () {
            Route::post('send-set-password-otp', [AuthController::class, 'sendSetPasswordOtp']);
            Route::post('set-or-update-password', [AuthController::class, 'setOrUpdatePassword']);
        });

        Route::middleware('permission:dashboard.sub-admin')->group(function () {
            Route::get('get-dashboard-details', SubAdmin\DashboardController::class);
            Route::post('auto-disable-inactive-vendors', [SubAdmin\DashboardController::class, 'autoDisable']);
        });

        Route::get('history', HistoryController::class)->middleware('permission:history.view-own');

        Route::middleware('permission:vendors.manage')->group(function () {
            Route::get('get-all-vendors', [SubAdmin\TeamController::class, 'vendors']);
            Route::post('onboard-vendor', [SubAdmin\TeamController::class, 'onboardVendor']);
            Route::post('import-vendors', [SubAdmin\TeamController::class, 'importVendors']);
            Route::put('update-vendor/{user}', [SubAdmin\TeamController::class, 'updateVendor']);
            Route::patch('enable-disable-vendor/{user}', [SubAdmin\TeamController::class, 'toggleVendor']);
            Route::patch('enable-vendor/{user}', [SubAdmin\TeamController::class, 'enableVendor']);
            Route::patch('soft-delete-vendor/{user}', [SubAdmin\TeamController::class, 'deleteVendor']);
        });

        // Also needed by the vendor form, to pick the vendor's supervisor.
        Route::get('get-all-supervisors', [SubAdmin\TeamController::class, 'supervisors'])->middleware('permission:supervisors.manage|vendors.manage');
        Route::middleware('permission:supervisors.manage')->group(function () {
            Route::post('onboard-supervisor', [SubAdmin\TeamController::class, 'onboardSupervisor']);
            Route::post('import-supervisors', [SubAdmin\TeamController::class, 'importSupervisors']);
            Route::put('update-supervisor/{user}', [SubAdmin\TeamController::class, 'updateSupervisor']);
            Route::patch('enable-disable-supervisor/{user}', [SubAdmin\TeamController::class, 'toggleSupervisor']);
            Route::patch('soft-delete-supervisor/{user}', [SubAdmin\TeamController::class, 'deleteSupervisor']);
        });

        Route::middleware('permission:routes.view')->group(function () {
            Route::get('get-all-routes', [SubAdmin\TeamController::class, 'routes']);
            Route::get('get-assigned-routes', [SubAdmin\TeamController::class, 'assignedRoutes']);
        });

        Route::middleware('permission:milk-reports.manage')->group(function () {
            Route::post('upload-excel-file', [SubAdmin\MilkReportController::class, 'upload']);
            Route::post('manual-milk-report-entry', [SubAdmin\MilkReportController::class, 'store']);
            Route::get('get-uploaded-milk-report', [SubAdmin\MilkReportController::class, 'index']);
            Route::put('update-milk-report/{milkReport}', [SubAdmin\MilkReportController::class, 'update']);
            Route::delete('delete-milk-report/{milkReport}', [SubAdmin\MilkReportController::class, 'destroy']);
            Route::post('bulk-delete-milk-reports', [SubAdmin\MilkReportController::class, 'bulkDestroy']);
        });

        Route::middleware('permission:sales-reports.manage')->group(function () {
            Route::post('upload-sales-report', [SubAdmin\SalesReportController::class, 'upload']);
            Route::post('add-sales-report', [SubAdmin\SalesReportController::class, 'store']);
            Route::get('get-uploaded-sales-report', [SubAdmin\SalesReportController::class, 'index']);
            Route::put('update-sales-report/{salesReport}', [SubAdmin\SalesReportController::class, 'update']);
            Route::delete('delete-sales-report/{salesReport}', [SubAdmin\SalesReportController::class, 'destroy']);
        });

        Route::middleware('permission:assets-reports.manage')->group(function () {
            Route::post('add-assets-report', [SubAdmin\AssetController::class, 'store']);
            Route::post('update-assets-report', [SubAdmin\AssetController::class, 'update']);
            Route::post('upload-assets-excel', [SubAdmin\AssetController::class, 'upload']);
            Route::get('get-assets-report', [SubAdmin\AssetController::class, 'index']);
            Route::get('get-uploaded-assets-report', [SubAdmin\AssetController::class, 'index']);
            Route::get('search-vendors', [SubAdmin\TeamController::class, 'searchVendors']);
            Route::get('get-asset-by-vlc-code', [SubAdmin\AssetController::class, 'byVlcCode']);
        });

        Route::get('get-issued-assets-report', [SubAdmin\AssetController::class, 'issued'])->middleware('permission:issued-assets.view-own');

        Route::middleware('permission:fixed-inventory.use')->group(function () {
            Route::get('fixed-inventory', [SubAdmin\FixedInventoryController::class, 'show']);
            Route::post('fixed-inventory/use', [SubAdmin\FixedInventoryController::class, 'use']);
        });

        Route::middleware('permission:milk-van-timetable.manage')->group(function () {
            Route::get('milk-van-timetable', [SubAdmin\MilkVanTimetableController::class, 'show']);
            Route::post('milk-van-timetable', [SubAdmin\MilkVanTimetableController::class, 'upload']);
            Route::put('milk-van-timetable/{routeNumber}', [SubAdmin\MilkVanTimetableController::class, 'updateRow']);
            Route::delete('milk-van-timetable/{routeNumber}', [SubAdmin\MilkVanTimetableController::class, 'deleteRow']);
        });
    });

    // ----------------------------------------------------------- Supervisor
    Route::prefix('supervisor')->group(function () {
        Route::get('get-profile-details', ProfileController::class)->middleware('permission:profile.view');
        Route::get('get-dashboard-details', [SupervisorPortalController::class, 'dashboard'])->middleware('permission:dashboard.supervisor');
        Route::middleware('permission:supervisor.vendors.view')->group(function () {
            Route::get('get-all-vendors', [SupervisorPortalController::class, 'vendors']);
            Route::get('get-all-vendors-by-routes', [SupervisorPortalController::class, 'vendorsByRoute']);
        });
        Route::middleware('permission:supervisor.reports.view')->group(function () {
            Route::get('get-milk-reports', [SupervisorPortalController::class, 'milkSummary']);
            Route::get('vendor/{vendorId}/reports', [SupervisorPortalController::class, 'vendorReports']);
            Route::get('get-uploaded-milk-report', [SupervisorPortalController::class, 'uploadedMilk']);
            Route::get('get-uploaded-sales-report', [SupervisorPortalController::class, 'uploadedSales']);
            Route::get('get-uploaded-assets-report', [SupervisorPortalController::class, 'uploadedAssets']);
        });
    });

    // --------------------------------------------------------------- Vendor
    Route::prefix('vendor')->group(function () {
        Route::get('profile-details', [VendorPortalController::class, 'profile'])->middleware('permission:vendor.profile.view');
        Route::middleware('permission:vendor.reports.view')->group(function () {
            Route::get('get-milk-report', [VendorPortalController::class, 'milk']);
            Route::get('get-sales-report', [VendorPortalController::class, 'sales']);
            Route::get('get-issued-assets', [VendorPortalController::class, 'assets']);
        });
    });
});
