<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\ApiException;
use App\Http\Requests\Admin\OnboardSubAdminRequest;
use App\Http\Requests\SubAdmin\OnboardSupervisorRequest;
use App\Http\Requests\SubAdmin\OnboardVendorRequest;
use App\Http\Requests\SuperAdmin\StoreAdminRequest;
use App\Models\User;
use App\Models\Zone;
use App\Support\RouteValue;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

/**
 * Bulk onboarding from a CSV / Excel sheet. The first non-empty row is the
 * header; every following row is validated with the same rules as the
 * matching onboarding form and then created through
 * UserManagementService::onboard(), so uniqueness, route checks, ownership
 * (onboarded_by) and the audit history are exactly those of a manual onboard.
 *
 * Rows are independent: valid rows are created, invalid rows are reported
 * back with their sheet row number and the reason.
 */
class UserImportService
{
    /** Normalised header text => API field name. */
    private const ALIASES = [
        'name' => 'name', 'fullname' => 'name',
        'nickname' => 'nickName',
        'email' => 'email', 'emailid' => 'email', 'emailaddress' => 'email', 'mail' => 'email',
        'phone' => 'phoneNumber', 'phoneno' => 'phoneNumber', 'phonenumber' => 'phoneNumber',
        'mobile' => 'phoneNumber', 'mobileno' => 'phoneNumber', 'mobilenumber' => 'phoneNumber',
        'contact' => 'phoneNumber', 'contactno' => 'phoneNumber', 'contactnumber' => 'phoneNumber',
        'vendorid' => 'vendorId', 'vendorcode' => 'vendorId', 'vlccode' => 'vendorId', 'vlcuploadercode' => 'vendorId',
        'supervisorid' => 'supervisorId', 'supervisorcode' => 'supervisorId',
        'zone' => 'zones', 'zones' => 'zones', 'zonename' => 'zones', 'zoneno' => 'zones',
        'route' => 'route', 'routeno' => 'route', 'routenumber' => 'route', 'rtno' => 'route',
        'routes' => 'routes', 'supervisorroutes' => 'routes', 'assignedroutes' => 'routes',
        'address' => 'addressLine', 'addressline' => 'addressLine', 'addressline1' => 'addressLine',
        'city' => 'city', 'state' => 'state',
        'pincode' => 'pincode', 'pin' => 'pincode', 'postalcode' => 'pincode', 'zipcode' => 'pincode', 'zip' => 'pincode',
        'subadminemail' => 'subAdminEmail', 'subadmin' => 'subAdminEmail', 'subadminemailid' => 'subAdminEmail',
    ];

    /** Column titles used in messages and in the downloadable template. */
    public const LABELS = [
        'name' => 'Name', 'nickName' => 'Nick Name', 'email' => 'Email', 'phoneNumber' => 'Phone Number',
        'vendorId' => 'Vendor ID', 'supervisorId' => 'Supervisor ID', 'zones' => 'Zones', 'zoneIds' => 'Zones', 'assignedSupervisorId' => 'Supervisor ID', 'route' => 'Route',
        'routes' => 'Routes', 'addressLine' => 'Address Line', 'city' => 'City', 'state' => 'State', 'pincode' => 'Pincode',
        'subAdminEmail' => 'Sub Admin Email',
    ];

    /** Fields whose values are 6-digit codes: Excel drops leading zeros from numbers. */
    private const SIX_DIGIT = ['vendorId', 'supervisorId', 'pincode'];

    public function __construct(
        private SpreadsheetReader $reader,
        private UserManagementService $users,
        private UploadStore $store,
    ) {}

    /** @var array<string, User|null> Sub Admins looked up by email during one import. */
    private array $owners = [];

    /**
     * Vendors / Supervisors are owned by $owner (default: the actor, i.e. a
     * Sub Admin importing their own team). With $ownerColumn (Admin imports)
     * an optional "Sub Admin Email" column picks the owner per row, falling
     * back to $owner.
     *
     * @return array{message: string, summary: array{total: int, created: int, failed: int}, results: list<array<string, mixed>>}
     */
    public function import(User $actor, Role $role, UploadedFile $file, ?User $owner = null, bool $ownerColumn = false): array
    {
        $this->owners = [];
        $extension = strtolower($file->getClientOriginalExtension());
        $matrix = $extension === 'csv'
            ? $this->csvMatrix($file->getRealPath())
            : $this->reader->matrix($file->getRealPath(), false, $extension === 'xls' ? 'Xls' : 'Xlsx')['matrix'];

        [$headerIndex, $columns] = $this->header($matrix, $role, $ownerColumn);
        $rows = [];
        foreach (array_slice($matrix, $headerIndex + 1, null, true) as $i => $cells) {
            $data = [];
            foreach ($columns as $col => $field) {
                $data[$field] = $this->clean($cells[$col] ?? '', $field);
            }
            if (array_filter($data, fn ($v) => $v !== '') === []) {
                continue;
            }
            $rows[$i + 1] = $data;
        }

        if ($rows === []) {
            throw new ApiException('The file has no data rows below the header.', 400);
        }
        $max = (int) config('dholpur.uploads.import_max_rows');
        if (count($rows) > $max) {
            throw new ApiException('The file has '.count($rows)." rows; at most {$max} can be imported at once.", 400);
        }

        $this->store->keep($file, 'user-imports/'.strtolower($role->value), $actor->id);

        $results = [];
        foreach ($rows as $rowNumber => $data) {
            $results[] = $this->importRow($actor, $role, $rowNumber, $data, $owner, $ownerColumn);
        }

        $created = count(array_filter($results, fn ($r) => $r['status'] === 'created'));
        $total = count($results);
        $label = $this->plural($role);

        return [
            'message' => $created === $total
                ? "All {$total} {$label} imported successfully."
                : "Imported {$created} of {$total} {$label}; ".($total - $created).' row(s) failed.',
            'summary' => ['total' => $total, 'created' => $created, 'failed' => $total - $created],
            'results' => $results,
        ];
    }

    /** API field names, in template order, for a role. Required ones first. */
    public static function fields(Role $role): array
    {
        return match ($role) {
            Role::Admin => ['name', 'email', 'phoneNumber', 'nickName', 'addressLine', 'city', 'state', 'pincode'],
            Role::SubAdmin => ['name', 'nickName', 'email', 'phoneNumber', 'zones', 'addressLine', 'city', 'state', 'pincode'],
            Role::Vendor => ['vendorId', 'name', 'email', 'phoneNumber', 'supervisorId', 'route', 'addressLine', 'city', 'state', 'pincode'],
            Role::Supervisor => ['supervisorId', 'name', 'email', 'phoneNumber', 'routes', 'addressLine', 'city', 'state', 'pincode'],
            default => throw new ApiException('Users of this role cannot be imported.', 400),
        };
    }

    private function importRow(User $actor, Role $role, int $rowNumber, array $data, ?User $owner, bool $ownerColumn): array
    {
        $result = [
            'row' => $rowNumber,
            'name' => $data['name'] ?? '',
            'email' => $data['email'] ?? '',
            'code' => $data['vendorId'] ?? $data['supervisorId'] ?? $data['zones'] ?? '',
        ];

        $routes = [];
        if ($role === Role::Supervisor) {
            $routes = $this->split($data['routes'] ?? '');
            $data['routes'] = $routes;
        }

        // Turn the sheet's names / codes into the IDs the onboarding form sends.
        try {
            if ($role === Role::SubAdmin) {
                $data['zoneIds'] = $this->zoneIds($data['zones']);
            }
            if ($ownerColumn) {
                $owner = $this->rowOwner($data['subAdminEmail'] ?? '', $owner);
            }
            if ($role === Role::Vendor) {
                $supervisor = $this->supervisor($data['supervisorId'], $ownerColumn ? $owner : ($owner ?? $actor));
                $data['assignedSupervisorId'] = $supervisor?->id;
                // An Admin's sheet may name only the supervisor: their Sub Admin is the owner.
                $owner ??= $ownerColumn ? $supervisor?->onboardedBy : null;
                $result['supervisor'] = $supervisor ? "{$supervisor->name} ({$supervisor->supervisor_id})" : $data['supervisorId'];
            } elseif ($ownerColumn && $owner === null) {
                throw new ApiException('Choose a Sub Admin or fill the Sub Admin Email column.');
            }
        } catch (ApiException $e) {
            return $result + ['status' => 'failed', 'message' => $e->getMessage()];
        }
        if ($ownerColumn && $owner !== null) {
            $result['subAdmin'] = $owner->email;
        }

        $request = match ($role) {
            Role::Admin => new StoreAdminRequest,
            Role::SubAdmin => new OnboardSubAdminRequest,
            Role::Vendor => new OnboardVendorRequest,
            Role::Supervisor => new OnboardSupervisorRequest,
        };
        $input = array_map(fn ($v) => $v === '' ? null : $v, $data);
        $messages = ['*.required' => 'The :attribute column is required.'] + $request->messages();
        $validator = Validator::make($input, $request->rules(), $messages, self::LABELS);
        if ($validator->fails()) {
            return $result + ['status' => 'failed', 'message' => implode(' ', $validator->errors()->all())];
        }

        $payload = $validator->validated();
        if ($role === Role::Admin) {
            $payload = array_map(fn ($v) => $v ?? '', $payload + ['addressLine' => '', 'city' => '', 'state' => '', 'pincode' => '']);
        }

        try {
            $routes = array_map([RouteValue::class, 'normalize'], $routes);
            $user = $this->users->onboard($actor, $role, $payload, $routes, $owner);
        } catch (ApiException $e) {
            return $result + ['status' => 'failed', 'message' => $e->getMessage()];
        } catch (QueryException) {
            return $result + ['status' => 'failed', 'message' => 'The record could not be saved (duplicate or invalid value).'];
        }

        return $result + ['status' => 'created', 'message' => 'Created.', '_id' => $user->id];
    }

    /**
     * Find the header: the first non-empty row. Unknown columns are ignored;
     * a missing required column fails the whole file.
     *
     * @param  list<list<mixed>>  $matrix
     * @return array{0: int, 1: array<int, string>}
     */
    private function header(array $matrix, Role $role, bool $ownerColumn): array
    {
        $allowed = self::fields($role);
        if ($ownerColumn) {
            $allowed[] = 'subAdminEmail';
        }
        foreach ($matrix as $i => $cells) {
            if (array_filter($cells, fn ($c) => trim((string) $c) !== '') === []) {
                continue;
            }
            $columns = [];
            foreach ($cells as $col => $title) {
                $key = preg_replace('/[^a-z0-9]/', '', strtolower((string) $title));
                $field = self::ALIASES[$key] ?? null;
                // Supervisors list their routes in one cell; accept "Route" too.
                if ($role === Role::Supervisor && $field === 'route') {
                    $field = 'routes';
                }
                if ($field !== null && in_array($field, $allowed, true) && ! in_array($field, $columns, true)) {
                    $columns[$col] = $field;
                }
            }

            $required = $this->requiredFields($role);
            $missing = array_diff($required, $columns);
            if ($missing !== []) {
                throw new ApiException(
                    'Missing column(s): '.implode(', ', array_map(fn ($f) => self::LABELS[$f], $missing))
                    .'. Download the template to see the expected header row.',
                    400,
                );
            }

            return [$i, $columns];
        }

        throw new ApiException('The file is empty.', 400);
    }

    /** @return list<string> several values in one cell: "7, LAKHANA" */
    private function split(string $cell): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,;|\r\n]+/', $cell)), fn ($v) => $v !== ''));
    }

    /** @return list<int> empty when the cell is blank (the validator reports it) */
    private function zoneIds(string $cell): array
    {
        $names = $this->split($cell);
        $zones = Zone::whereIn('name', $names)->get();
        $known = $zones->map(fn (Zone $z) => mb_strtolower($z->name))->all();
        $missing = array_filter($names, fn ($n) => ! in_array(mb_strtolower($n), $known, true));
        if ($missing !== []) {
            throw new ApiException('Zone(s) not found: '.implode(', ', $missing).'. Add them in Manage Zones first.');
        }

        return $zones->pluck('id')->all();
    }

    /** The row's own Sub Admin when its email is filled, else the one chosen for the file. */
    private function rowOwner(string $email, ?User $default): ?User
    {
        $email = strtolower($email);
        if ($email === '') {
            return $default;
        }

        return $this->ownerByEmail($email) ?? throw new ApiException("No active Sub Admin has the email \"{$email}\".");
    }

    /** Find a vendor's supervisor by code, within $subAdmin's team when known. */
    private function supervisor(string $code, ?User $subAdmin): ?User
    {
        if ($code === '') {
            return null;
        }
        $supervisor = User::ofRole(Role::Supervisor)->where('supervisor_id', $code)
            ->where('deleted', false)->where('disabled', false)
            ->when($subAdmin, fn ($q) => $q->where('onboarded_by', $subAdmin->id))->first();
        if ($supervisor === null) {
            throw new ApiException("No active supervisor with Supervisor ID {$code}".($subAdmin ? " in Sub Admin {$subAdmin->name}'s team." : '.'));
        }
        if ($subAdmin === null && ! $supervisor->onboardedBy?->isActive()) {
            throw new ApiException("Supervisor {$code} has no active Sub Admin.");
        }

        return $supervisor;
    }

    private function ownerByEmail(string $email): ?User
    {
        return $this->owners[$email] ??= User::ofRole(Role::SubAdmin)
            ->where('email', $email)->where('deleted', false)->where('disabled', false)->first();
    }

    private function requiredFields(Role $role): array
    {
        return match ($role) {
            Role::Admin => ['name', 'email', 'phoneNumber'],
            Role::Supervisor => array_values(array_diff(self::fields($role), ['routes'])),
            default => self::fields($role),
        };
    }

    /**
     * CSV is read as plain text (no number guessing, so "001234" and "12"
     * stay as typed). Handles a UTF-8 BOM, Excel's Windows-1252 export and
     * comma, semicolon or tab separators.
     *
     * @return list<list<string>>
     */
    private function csvMatrix(string $path): array
    {
        $text = (string) file_get_contents($path);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $firstLine = strtok($text, "\r\n") ?: '';
        $counts = [',' => substr_count($firstLine, ','), ';' => substr_count($firstLine, ';'), "\t" => substr_count($firstLine, "\t")];
        arsort($counts);
        $delimiter = array_key_first($counts);

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $text);
        rewind($fh);
        $matrix = [];
        while (($row = fgetcsv($fh, null, $delimiter, '"', '')) !== false) {
            $matrix[] = array_map(fn ($v) => (string) $v, $row);
        }
        fclose($fh);

        return $matrix;
    }

    private function clean(mixed $value, string $field): string
    {
        $numeric = is_int($value) || is_float($value);
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = sprintf('%.0f', $value);
        }
        $value = trim((string) $value);
        if ($numeric && in_array($field, self::SIX_DIGIT, true) && preg_match('/^\d{1,5}$/', $value)) {
            $value = str_pad($value, 6, '0', STR_PAD_LEFT);
        }

        return $value;
    }

    private function plural(Role $role): string
    {
        return match ($role) {
            Role::Admin => 'admins',
            Role::SubAdmin => 'sub-admins',
            Role::Vendor => 'vendors',
            Role::Supervisor => 'supervisors',
            default => 'users',
        };
    }
}
