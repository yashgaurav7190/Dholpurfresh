<?php

namespace App\Logging;

use Illuminate\Http\Request;

/** Which log file (module) an API request belongs to. First match wins. */
class LogModules
{
    /** Pattern on the path without "api/" => module. */
    private const PATTERNS = [
        '#^supervisor/#' => 'supervisor-app',
        '#^vendor/#' => 'vendor-app',
        '#^auth(/|$)|set-password|update-password#' => 'auth',
        '#^super-admin/logs#' => 'system-logs',
        '#^admin/queue#' => 'queue',
        '#login-settings#' => 'login-settings',
        '#^super-admin/roles#' => 'permissions',
        '#^(super-admin|records)/admins#' => 'admins',
        '#maintenance#' => 'maintenance',
        '#dashboard#' => 'dashboard',
        '#/history#' => 'history',
        '#profile#' => 'profile',
        '#fixed-inventory#' => 'fixed-inventory',
        '#timetable#' => 'milk-van-timetable',
        '#issued-assets#' => 'issued-assets',
        '#asset#' => 'assets',
        '#milk-report|upload-excel-file#' => 'milk-reports',
        '#sales-report#' => 'sales-reports',
        '#supervisor#' => 'supervisors',
        '#vendor#' => 'vendors',
        '#zone#' => 'zones',
        '#route#' => 'routes',
        '#team-onboarding#' => 'onboarding',
        '#/[a-z-]*sub-admin#' => 'sub-admins',
    ];

    public static function forRequest(Request $request): string
    {
        return self::forPath($request->path());
    }

    public static function forPath(string $path): string
    {
        $path = preg_replace('#^api/?#', '', $path);
        foreach (self::PATTERNS as $pattern => $module) {
            if (preg_match($pattern, $path)) {
                return $module;
            }
        }

        return 'other';
    }
}
