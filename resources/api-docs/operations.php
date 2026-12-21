<?php

use App\Support\AssetFields;

/*
| Descriptions for the API documentation (Swagger UI at /docs/api).
|
| 'METHOD path' => [tag, summary, description (optional), options (optional)]
|
| Paths, request bodies, permissions, roles, rate limits and error codes come
| from the routes and FormRequests. Only describe here what the code cannot
| say. ApiDocsTest fails when a route is missing or an entry is stale.
|
| Options:  status  success code when it is not 200
|           query   query parameters: name => [type, description]
|           body    extra JSON fields the FormRequest does not list: name => [type, description, required?]
|           errors  extra error codes: code => description
*/

$paging = ['page' => ['integer', 'Page number, from 1.'], 'limit' => ['integer', 'Rows per page (default 10).']];
$search = ['search' => ['string', 'Free-text search.']];
$dates = ['startDate' => ['date', 'From this date (YYYY-MM-DD).'], 'endDate' => ['date', 'Up to this date (YYYY-MM-DD).']];
$deleted = ['deleted' => ['boolean', 'Admins only: `1` returns only the deleted records.']];
$assets = [];
foreach (AssetFields::LABELS as $key => $label) {
    $assets[$key] = ['integer', "{$label}: whole number, 0 or more."];
}
$import = 'Accepts `.csv`, `.xls` or `.xlsx`. The first non-empty row is the header. Each row is checked on its own: good rows are created and bad rows are reported, so the answer is **200 even when some rows fail**. Read `summary` and `results`.';
$unused = [409 => 'Still in use, so it cannot be deleted.'];

return [
    'GET /' => ['System', 'API check', 'Answers when the API is running. No sign-in needed.'],

    // ------------------------------------------------------------ Sign-in
    'GET auth/login-options' => ['Sign-in: website', 'Which sign-in methods are offered'],
    'POST auth/signin-password' => ['Sign-in: website', 'Sign in with a password', 'Returns a token. If the account uses two-factor authentication it returns `{twoFactorRequired: true, challengeToken}` instead; continue with `two-factor-challenge`. Use role `Admin` for Admins and Super Admins, `SubAdmin` for Sub Admins.', ['errors' => [401 => 'Wrong email or password.', 403 => 'Password sign-in is off, or the account is disabled.']]],
    'POST auth/signin' => ['Sign-in: website', 'Email code, step 1: send the code', 'Emails a 6-digit code (valid 10 minutes). A new code can be asked for after 60 seconds.', ['errors' => [403 => 'Email codes are off, or the account is disabled.', 404 => 'No such user.']]],
    'POST auth/verify-account' => ['Sign-in: website', 'Email code, step 2: check the code and sign in', 'Same answer as `signin-password`.', ['errors' => [401 => 'Wrong or expired code.']]],
    'POST auth/two-factor-challenge' => ['Sign-in: website', 'Finish sign-in with a two-factor code', '`code` is a code from the authenticator app or a recovery code. The challenge lasts 5 minutes and allows 5 attempts.', ['errors' => [401 => 'Wrong code or expired challenge.']]],
    'POST auth/passkey/options' => ['Sign-in: website', 'Passkey, step 1: get a challenge', 'Pass `options` to the browser\'s WebAuthn call. Cannot be completed from Swagger UI.', ['errors' => [403 => 'Passkeys are off.']]],
    'POST auth/passkey/signin' => ['Sign-in: website', 'Passkey, step 2: sign in', 'Skips the two-factor step.', ['errors' => [401 => 'Passkey not registered for this panel.']]],
    'POST auth/forgot-password' => ['Sign-in: website', 'Forgot password: email a code', 'The answer is the same whether or not the account exists.'],
    'POST auth/reset-password' => ['Sign-in: website', 'Set a new password with the emailed code', 'Signs the user out on every device.'],
    'POST auth/vendor-supervisor-signin' => ['Sign-in: mobile app', 'Step 1: start sign-in for a Vendor or Supervisor', 'No email is sent: Vendors and Supervisors use the fixed code from `OTP_FIXED_CODE`.', ['errors' => [403 => 'Not a Vendor or Supervisor, or the account is disabled.', 404 => 'No such user.']]],
    'POST auth/vendor-supervisor-verify-account' => ['Sign-in: mobile app', 'Step 2: check the code and sign in', null, ['errors' => [401 => 'Wrong or expired code.']]],

    'POST auth' => ['My account', 'Check the token and get the signed-in user', 'Returns the user and their permissions.', ['errors' => [423 => 'Sub Admins only: maintenance mode is on.']]],
    'POST auth/logout' => ['My account', 'Sign out (deletes the current token)'],
    'POST auth/verify-password' => ['My account', 'Confirm the password again', 'Used before opening sensitive pages.', ['errors' => [401 => 'Wrong password.']]],
    'POST auth/send-set-password-otp' => ['My account', 'Change password, step 1: email a code'],
    'POST auth/set-or-update-password' => ['My account', 'Change password, step 2: save the new password', 'At least 8 characters with letters and numbers.'],
    'GET auth/security' => ['My account', 'My security settings', 'Password, two-factor authentication, passkeys.'],
    'POST auth/security/two-factor' => ['My account', 'Two-factor, step 1: get the QR code', 'Not active until confirmed.', ['errors' => [409 => 'Already on.']]],
    'POST auth/security/two-factor/confirm' => ['My account', 'Two-factor, step 2: confirm and turn on', 'Returns 8 recovery codes. They are shown only once.'],
    'POST auth/security/two-factor/recovery-codes' => ['My account', 'Create new recovery codes', 'The old codes stop working.'],
    'DELETE auth/security/two-factor' => ['My account', 'Turn two-factor off', null, ['body' => ['code' => ['string', 'Current app code or a recovery code.', true]], 'errors' => [400 => 'Wrong code.']]],
    'POST auth/security/passkeys/options' => ['My account', 'Add passkey, step 1: get a challenge', 'Cannot be completed from Swagger UI.'],
    'POST auth/security/passkeys' => ['My account', 'Add passkey, step 2: save it', null, ['status' => 201]],
    'DELETE auth/security/passkeys/{id}' => ['My account', 'Remove one of my passkeys'],

    // -------------------------------------------------------------- Admin
    'GET admin/get-profile-details' => ['Admin: general', 'My profile'],
    'GET admin/get-dashboard-details' => ['Admin: general', 'Dashboard totals'],
    'GET admin/get-maintenance-status' => ['Admin: general', 'Is maintenance mode on?'],
    'POST admin/enable-maintenance-mode' => ['Admin: general', 'Turn maintenance mode on', 'Sub Admins get 423 until it is turned off. Admins keep working.'],
    'POST admin/disable-maintenance-mode' => ['Admin: general', 'Turn maintenance mode off'],
    'GET admin/history' => ['Admin: general', 'Full audit history', null, ['query' => ['page' => $paging['page'], 'limit' => ['integer', 'Rows per page (default 50, at most 200).'], 'actorId' => ['integer', 'Only actions by this user.'], 'actorRole' => ['string', 'Only actions by this role, e.g. `SubAdmin`.'], 'actionType' => ['string', 'e.g. `CREATE`, `UPDATE`, `DELETE`, `LOGIN`, `ACCESS`.'], 'targetType' => ['string', 'e.g. `User`, `Route`, `MilkReport`.']] + $search]],

    'GET admin/get-all-routes' => ['Admin: routes and zones', 'List routes', null, ['query' => $deleted]],
    'POST admin/add-route' => ['Admin: routes and zones', 'Add a route', null, ['status' => 201, 'errors' => [409 => 'Already exists, or was deleted earlier (restore it).']]],
    'PUT admin/edit-route/{route}' => ['Admin: routes and zones', 'Rename a route', null, ['errors' => [409 => 'Another route has this value.']]],
    'DELETE admin/delete-route/{route}' => ['Admin: routes and zones', 'Delete a route', null, ['errors' => $unused]],
    'GET admin/get-all-zones' => ['Admin: routes and zones', 'List zones', null, ['query' => $deleted]],
    'POST admin/add-zone' => ['Admin: routes and zones', 'Add a zone', null, ['status' => 201, 'errors' => [409 => 'Already exists, or was deleted earlier (restore it).']]],
    'PUT admin/edit-zone/{zone}' => ['Admin: routes and zones', 'Rename a zone', null, ['errors' => [409 => 'Another zone has this name.']]],
    'DELETE admin/delete-zone/{zone}' => ['Admin: routes and zones', 'Delete a zone', null, ['errors' => $unused]],

    'GET admin/get-all-sub-admins' => ['Admin: team', 'List Sub Admins', null, ['query' => $deleted]],
    'POST admin/onboard-sub-admin' => ['Admin: team', 'Add a Sub Admin', 'A Sub Admin needs at least one zone.', ['status' => 201, 'errors' => [409 => 'Email already used.']]],
    'PUT admin/update-sub-admin/{user}' => ['Admin: team', 'Edit a Sub Admin', 'Send only the fields to change. An email or ID that is already used returns 400.'],
    'POST admin/import-sub-admins' => ['Admin: team', 'Import Sub Admins from CSV or Excel', $import.' Columns: Name, Nick Name, Email, Phone Number, Zones (comma-separated, must exist), Address Line, City, State, Pincode.'],
    'GET admin/team-onboarding-options' => ['Admin: team', 'Lists for the onboarding forms', 'Active Sub Admins, supervisors and routes.'],
    'POST admin/onboard-supervisor' => ['Admin: team', 'Add a supervisor for a Sub Admin', null, ['status' => 201, 'errors' => [409 => 'Email or supervisor ID already used.']]],
    'POST admin/onboard-vendor' => ['Admin: team', 'Add a vendor for a Sub Admin', 'The supervisor must belong to that Sub Admin and have the vendor\'s route.', ['status' => 201, 'errors' => [409 => 'Email or vendor ID already used.']]],
    'POST admin/import-supervisors' => ['Admin: team', 'Import supervisors for any Sub Admin', $import.' Optional column `Sub Admin Email` picks the owner per row; `subAdminId` is the default owner.'],
    'POST admin/import-vendors' => ['Admin: team', 'Import vendors for any Sub Admin', $import.' Optional column `Sub Admin Email` picks the owner per row; `subAdminId` is the default owner.'],
    'GET admin/get-all-supervisors' => ['Admin: team', 'List all supervisors', 'The list is under the key `vendors`. This is kept for older clients.', ['query' => $deleted]],
    'GET admin/get-all-vendors' => ['Admin: team', 'List all vendors', null, ['query' => $deleted]],

    'GET admin/get-all-issued-assets-report' => ['Admin: assets and inventory', 'List assets issued to every Sub Admin', null, ['query' => $paging + $deleted, 'errors' => [404 => 'Nothing issued yet (with an empty `data` list).']]],
    'GET admin/get-issued-assets-report' => ['Admin: assets and inventory', 'Assets issued to one Sub Admin', null, ['query' => ['subAdminId' => ['integer', 'The Sub Admin.', true]]]],
    'POST admin/add-issued-assets' => ['Admin: assets and inventory', 'Issue assets to a Sub Admin', 'Once per Sub Admin; afterwards use `update-issued-assets`.', ['status' => 201, 'errors' => [409 => 'Assets were already issued to this Sub Admin.']]],
    'POST admin/update-issued-assets' => ['Admin: assets and inventory', 'Change issued quantities', 'Send `_id` of the issued-assets record. Quantities cannot go below what is already used.'],
    'GET admin/fixed-inventory' => ['Admin: assets and inventory', 'Fixed inventory of a Sub Admin', null, ['query' => ['subAdminId' => ['integer', 'The Sub Admin.', true]] + $deleted]],
    'POST admin/fixed-inventory/upload' => ['Admin: assets and inventory', 'Upload the fixed inventory list', 'Excel file with an item name and a quantity column.'],
    'POST admin/fixed-inventory' => ['Admin: assets and inventory', 'Set issued quantities', 'Only items from the uploaded list.', ['errors' => [409 => 'The same item is listed twice.']]],

    'GET admin/queue' => ['Admin: queue and schedule', 'Jobs, failed jobs and scheduled tasks'],
    'DELETE admin/queue/jobs' => ['Admin: queue and schedule', 'Delete all waiting jobs', 'Jobs already running are kept.'],
    'DELETE admin/queue/jobs/{id}' => ['Admin: queue and schedule', 'Delete one waiting job', null, ['errors' => [409 => 'The job is already running or finished.']]],
    'POST admin/queue/failed/retry-all' => ['Admin: queue and schedule', 'Retry all failed jobs'],
    'POST admin/queue/failed/{uuid}/retry' => ['Admin: queue and schedule', 'Retry one failed job'],
    'DELETE admin/queue/failed/{uuid}' => ['Admin: queue and schedule', 'Delete one failed job'],

    // -------------------------------------------------------- Super Admin
    'GET super-admin/admins' => ['Super Admin', 'List Admin accounts', null, ['query' => $deleted]],
    'POST super-admin/admins' => ['Super Admin', 'Add an Admin', null, ['status' => 201, 'errors' => [409 => 'Email already used.']]],
    'PUT super-admin/admins/{user}' => ['Super Admin', 'Edit an Admin', 'Send only the fields to change. `zoneIds` is ignored for Admins.'],
    'PATCH super-admin/admins/{user}/enable-disable' => ['Super Admin', 'Enable or disable an Admin'],
    'POST super-admin/admins/import' => ['Super Admin', 'Import Admins from CSV or Excel', $import.' Columns: Name, Email, Phone Number, and optionally Nick Name, Address Line, City, State, Pincode.'],
    'GET super-admin/roles' => ['Super Admin', 'Roles and their permissions'],
    'PUT super-admin/roles/{role}' => ['Super Admin', 'Change the permissions of a role', 'Send the full list. The Super Admin always keeps the locked permissions.'],
    'GET super-admin/login-settings' => ['Super Admin', 'Sign-in settings'],
    'PUT super-admin/login-settings' => ['Super Admin', 'Change the sign-in settings', 'Password or email code must stay on, and the default method must be on.'],
    'POST super-admin/vendors/enable-all' => ['Super Admin', 'Enable every disabled vendor', 'For all Sub Admins. Deleted vendors are left alone. Each vendor then has 7 days (`VENDOR_INACTIVE_DAYS`) to send milk before it is disabled automatically.'],
    'GET super-admin/logs' => ['Super Admin', 'Days that have system logs, and the files of one day'],
    'GET super-admin/logs/entries' => ['Super Admin', 'Read and search log entries'],

    // ---------------------------------------------------------- Sub Admin
    'GET sub-admin/get-profile-details' => ['Sub Admin: general', 'My profile'],
    'GET sub-admin/get-dashboard-details' => ['Sub Admin: general', 'Dashboard totals', 'Also disables vendors who have sent no milk for 7 days (`VENDOR_INACTIVE_DAYS`).'],
    'POST sub-admin/auto-disable-inactive-vendors' => ['Sub Admin: general', 'Disable inactive vendors now'],
    'GET sub-admin/history' => ['Sub Admin: general', 'History of my actions and records', null, ['query' => ['page' => $paging['page'], 'limit' => ['integer', 'Rows per page (default 50, at most 200).'], 'actorId' => ['integer', 'Only actions by this user.'], 'actionType' => ['string', 'e.g. `CREATE`, `UPDATE`, `DELETE`.'], 'targetType' => ['string', 'e.g. `User`, `MilkReport`.']] + $search]],
    'POST sub-admin/send-set-password-otp' => ['Sub Admin: general', 'Change password, step 1: email a code', 'Same as `auth/send-set-password-otp`.'],
    'POST sub-admin/set-or-update-password' => ['Sub Admin: general', 'Change password, step 2: save the new password', 'Same as `auth/set-or-update-password`.'],

    'GET sub-admin/get-all-vendors' => ['Sub Admin: team', 'List vendors'],
    'POST sub-admin/onboard-vendor' => ['Sub Admin: team', 'Add a vendor', 'The supervisor must be active and have the vendor\'s route. The new vendor is returned under the key `subAdmin` (kept for older clients).', ['status' => 201, 'errors' => [409 => 'Email or vendor ID already used.']]],
    'PUT sub-admin/update-vendor/{user}' => ['Sub Admin: team', 'Edit a vendor', 'Send only the fields to change. An email or ID that is already used returns 400.'],
    'PATCH sub-admin/enable-disable-vendor/{user}' => ['Sub Admin: team', 'Enable or disable a vendor'],
    'PATCH sub-admin/enable-vendor/{user}' => ['Sub Admin: team', 'Enable a vendor'],
    'PATCH sub-admin/soft-delete-vendor/{user}' => ['Sub Admin: team', 'Delete a vendor', 'An Admin can restore it.'],
    'POST sub-admin/import-vendors' => ['Sub Admin: team', 'Import vendors from CSV or Excel', $import.' Columns: Vendor ID, Name, Email, Phone Number, Supervisor ID, Route, Address Line, City, State, Pincode.'],
    'GET sub-admin/get-all-supervisors' => ['Sub Admin: team', 'List supervisors'],
    'POST sub-admin/onboard-supervisor' => ['Sub Admin: team', 'Add a supervisor', 'Every route must exist. The new supervisor is returned under the key `subAdmin` (kept for older clients).', ['status' => 201, 'errors' => [409 => 'Email or supervisor ID already used.']]],
    'PUT sub-admin/update-supervisor/{user}' => ['Sub Admin: team', 'Edit a supervisor', 'Send only the fields to change. An email or ID that is already used returns 400.', ['errors' => [409 => 'A vendor still uses a route that is being removed.']]],
    'PATCH sub-admin/enable-disable-supervisor/{user}' => ['Sub Admin: team', 'Enable or disable a supervisor'],
    'PATCH sub-admin/soft-delete-supervisor/{user}' => ['Sub Admin: team', 'Delete a supervisor', null, ['errors' => [409 => 'The supervisor still has vendors.']]],
    'POST sub-admin/import-supervisors' => ['Sub Admin: team', 'Import supervisors from CSV or Excel', $import.' Columns: Supervisor ID, Name, Email, Phone Number, Routes (comma-separated), Address Line, City, State, Pincode.'],
    'GET sub-admin/get-all-routes' => ['Sub Admin: team', 'List all routes'],
    'GET sub-admin/get-assigned-routes' => ['Sub Admin: team', 'Routes used by my team'],

    'POST sub-admin/upload-excel-file' => ['Sub Admin: milk reports', 'Upload the MCC Milk Register', 'Header on row 6: Doc Date, Shift, Vlc Uploader Code, VLC Name, Milk Weight(LTR), FAT(%), SNF(%). A date and shift can be uploaded once. Future dates are refused.', ['errors' => [400 => 'Unreadable file, future date, or that date and shift is already uploaded (see `conflicts`).']]],
    'POST sub-admin/manual-milk-report-entry' => ['Sub Admin: milk reports', 'Add one milk entry', null, ['status' => 201]],
    'GET sub-admin/get-uploaded-milk-report' => ['Sub Admin: milk reports', 'List milk reports', 'Disabled records are listed but not counted in `summary`.', ['query' => $paging + $search + $dates + ['shift' => ['string', '`Morning`, `Evening` or `All`.']] + $deleted]],
    'PUT sub-admin/update-milk-report/{milkReport}' => ['Sub Admin: milk reports', 'Edit a milk report', 'The old values are kept in `history`.'],
    'DELETE sub-admin/delete-milk-report/{milkReport}' => ['Sub Admin: milk reports', 'Delete a milk report', 'An Admin can restore it.'],
    'POST sub-admin/bulk-delete-milk-reports' => ['Sub Admin: milk reports', 'Delete the reports of a date and shift', null, ['errors' => [404 => 'Nothing found for that date and shift.']]],

    'POST sub-admin/upload-sales-report' => ['Sub Admin: sales reports', 'Upload a sales report', 'Header on row 5: Document_date, VLC Uploader Code, Item Code, Item Name, Quantity.'],
    'POST sub-admin/add-sales-report' => ['Sub Admin: sales reports', 'Add one sales entry', null, ['status' => 201, 'errors' => [422 => 'Invalid `docDate`.']]],
    'GET sub-admin/get-uploaded-sales-report' => ['Sub Admin: sales reports', 'List sales reports', null, ['query' => $paging + $search + $dates + $deleted]],
    'PUT sub-admin/update-sales-report/{salesReport}' => ['Sub Admin: sales reports', 'Edit a sales report', 'The old values are kept in `history`.'],
    'DELETE sub-admin/delete-sales-report/{salesReport}' => ['Sub Admin: sales reports', 'Delete a sales report', 'An Admin can restore it.'],

    'GET sub-admin/get-issued-assets-report' => ['Sub Admin: assets', 'Assets issued to me, and how many are used', null, ['errors' => [404 => 'No assets issued yet.']]],
    'POST sub-admin/add-assets-report' => ['Sub Admin: assets', 'Record assets handed to a VLC', 'One record per VLC code + RT number. Quantities are taken from the issued stock.', ['body' => $assets, 'errors' => [400 => 'Not enough stock (see `detailedErrors`).', 409 => 'This VLC code + RT number already has a record.']]],
    'POST sub-admin/update-assets-report' => ['Sub Admin: assets', 'Change the assets of a VLC', 'Finds the record by `vlcCode` + `rtNo`.', ['body' => $assets, 'errors' => [400 => 'Not enough stock, or nothing changed.', 404 => 'No such record.']]],
    'POST sub-admin/upload-assets-excel' => ['Sub Admin: assets', 'Upload an assets sheet', 'Rows are matched by VLC Code + RT No. One bad row rejects the whole file (see `detailedErrors`).'],
    'GET sub-admin/get-assets-report' => ['Sub Admin: assets', 'List asset records', null, ['query' => $paging + $search + $deleted]],
    'GET sub-admin/get-uploaded-assets-report' => ['Sub Admin: assets', 'List asset records (older name)', 'Same as `get-assets-report`.', ['query' => $paging + $search + $deleted]],
    'GET sub-admin/get-asset-by-vlc-code' => ['Sub Admin: assets', 'Asset records of one VLC', null, ['query' => ['vlcCode' => ['string', 'The VLC code.', true]]]],
    'GET sub-admin/search-vendors' => ['Sub Admin: assets', 'Find a vendor by ID or name', null, ['query' => $search + ['limit' => ['integer', 'At most 50 (default 10).']]]],

    'GET sub-admin/fixed-inventory' => ['Sub Admin: inventory and timetable', 'My fixed inventory'],
    'POST sub-admin/fixed-inventory/use' => ['Sub Admin: inventory and timetable', 'Record used items', null, ['errors' => [400 => 'Not enough units left.', 404 => 'Item not found.']]],
    'GET sub-admin/milk-van-timetable' => ['Sub Admin: inventory and timetable', 'Milk van timetable', '`timetable` is `null` until one is uploaded.', ['query' => $deleted]],
    'POST sub-admin/milk-van-timetable' => ['Sub Admin: inventory and timetable', 'Upload the timetable', 'Needs an `RT NO` column; other columns are free. Rows with a known RT NO are replaced, the rest are added.'],
    'PUT sub-admin/milk-van-timetable/{routeNumber}' => ['Sub Admin: inventory and timetable', 'Edit a timetable row', '`row` holds the cells by column name.'],
    'DELETE sub-admin/milk-van-timetable/{routeNumber}' => ['Sub Admin: inventory and timetable', 'Delete a timetable row'],

    // ------------------------------------------------ Supervisor, Vendor
    'GET supervisor/get-profile-details' => ['Supervisor', 'My profile'],
    'GET supervisor/get-dashboard-details' => ['Supervisor', 'Dashboard totals'],
    'GET supervisor/get-all-vendors' => ['Supervisor', 'My vendors', 'Without `limit` all vendors are returned.', ['query' => $paging + $search]],
    'GET supervisor/get-all-vendors-by-routes' => ['Supervisor', 'My vendors on one route', null, ['query' => ['route' => ['string', 'One of my routes.', true]] + $paging + $search, 'errors' => [403 => 'The route is not assigned to me.']]],
    'GET supervisor/get-milk-reports' => ['Supervisor', 'Milk totals of my vendors', null, ['query' => $dates]],
    'GET supervisor/vendor/{vendorId}/reports' => ['Supervisor', 'All reports of one vendor', 'Milk, sales, assets and daily totals.', ['query' => $dates]],
    'GET supervisor/get-uploaded-milk-report' => ['Supervisor', 'Milk reports of my vendors', null, ['query' => $paging]],
    'GET supervisor/get-uploaded-sales-report' => ['Supervisor', 'Sales reports of my vendors', null, ['query' => $paging]],
    'GET supervisor/get-uploaded-assets-report' => ['Supervisor', 'Asset records of my vendors', null, ['query' => $paging]],
    'GET vendor/profile-details' => ['Vendor', 'My profile'],
    'GET vendor/get-milk-report' => ['Vendor', 'My milk reports', null, ['query' => $paging + $search + $dates]],
    'GET vendor/get-sales-report' => ['Vendor', 'My sales reports', null, ['query' => $paging + $search + $dates]],
    'GET vendor/get-issued-assets' => ['Vendor', 'Assets given to me'],

    // ------------------------- /api/records/{type}/… (one entry per action)
    'PATCH records/*/{id}/enable-disable' => ['Enable, disable, delete, restore', 'Enable or disable: :type', 'Disabled people cannot sign in. Disabled reports are hidden from supervisors and vendors and left out of totals.', ['errors' => [400 => 'Already in that state, or `disabled` is missing.']]],
    'DELETE records/*/{id}' => ['Enable, disable, delete, restore', 'Delete: :type', 'Nothing is erased; an Admin can restore it.', ['errors' => [409 => 'Something else still depends on this record.']]],
    'PATCH records/*/{id}/restore' => ['Enable, disable, delete, restore', 'Restore: :type', 'Admins only.', ['errors' => [409 => 'Cannot be restored now, for example because stock is no longer available.']]],
];
