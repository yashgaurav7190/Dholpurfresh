<?php

namespace App\Services\MongoImport;

use App\Enums\Role;
use App\Models\AssetsReport;
use App\Models\CollectionRoute;
use App\Models\FixedInventory;
use App\Models\History;
use App\Models\IssuedAsset;
use App\Models\MaintenanceSetting;
use App\Models\MilkReport;
use App\Models\MilkVanTimetable;
use App\Models\SalesReport;
use App\Models\UsedAsset;
use App\Models\User;
use App\Models\Zone;
use App\Services\UserManagementService;
use App\Support\AssetFields;
use App\Support\RouteValue;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Copies the legacy Mongo collections into MySQL (see DATABASE_MAPPING.md).
 *
 * Repeatable: every imported row keeps its ObjectId in `legacy_id` and is
 * updated in place on the next run; embedded history arrays are rebuilt.
 * ObjectId references become foreign keys through the legacy_id maps.
 * Each document is imported in its own transaction so one bad record is
 * reported instead of aborting the run. The source is only ever read.
 */
class MongoImporter
{
    /** Mongo collection names, in dependency order. */
    public const COLLECTIONS = [
        'users', 'routes', 'milkreports', 'salesreports', 'assetsreports',
        'issued-assets-to-sub-admins', 'used-assets-to-vendors', 'fixedInventories',
        'milkVanTimetables', 'histories', 'maintenances',
    ];

    /** @var array<string, int> legacy user ObjectId => users.id */
    private array $userIds = [];

    /** @var array<string, array{read: int, created: int, updated: int, skipped: int, failed: int}> */
    private array $stats = [];

    /** @var list<array{collection: string, id: string|null, error: string}> */
    private array $failures = [];

    /** @var callable|null */
    private $progress;

    public function __construct(private MongoSource $source) {}

    public function onProgress(callable $callback): void
    {
        $this->progress = $callback;
    }

    /**
     * @param  list<string>|null  $only
     * @return array{stats: array, failures: list<array>}
     */
    public function run(?array $only = null): array
    {
        foreach (self::COLLECTIONS as $collection) {
            if ($only !== null && ! in_array($collection, $only, true) && $collection !== 'users') {
                continue;
            }
            $this->stats[$collection] = ['read' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
            $method = 'import'.str_replace(['-', ' '], '', ucwords($collection, '-'));
            foreach ($this->source->documents($collection) as $doc) {
                $this->stats[$collection]['read']++;
                try {
                    $result = DB::transaction(fn () => $this->{$method}($doc));
                    $this->stats[$collection][$result]++;
                } catch (Throwable $e) {
                    $this->stats[$collection]['failed']++;
                    $this->failures[] = ['collection' => $collection, 'id' => isset($doc['_id']) ? (string) $doc['_id'] : null, 'error' => $e->getMessage()];
                }
            }
            if ($collection === 'users') {
                $this->linkOnboardedBy();
            }
            if ($this->progress) {
                ($this->progress)($collection, $this->stats[$collection]);
            }
        }

        return ['stats' => $this->stats, 'failures' => $this->failures];
    }

    // ------------------------------------------------------------- users

    private function importUsers(array $doc): string
    {
        $role = Role::tryFrom((string) ($doc['role'] ?? ''));
        if (! $role) {
            throw new \RuntimeException('Unknown role '.json_encode($doc['role'] ?? null));
        }
        $email = strtolower(trim((string) ($doc['email'] ?? '')));
        if ($email === '') {
            throw new \RuntimeException('Missing email');
        }

        $user = User::where('legacy_id', $doc['_id'])->first()
            ?? User::where('email', $email)->whereNull('legacy_id')->first()
            ?? new User;
        $created = ! $user->exists;

        $user->fill([
            'name' => (string) ($doc['name'] ?? $email),
            'nick_name' => $doc['nickName'] ?? null,
            'email' => $email,
            'phone_no' => (string) ($doc['phoneNo'] ?? ''),
            'vendor_id' => self::str($doc['vendorId'] ?? null),
            'supervisor_id' => self::str($doc['supervisorId'] ?? null),
            'route' => isset($doc['route']) && $doc['route'] !== '' ? RouteValue::normalize($doc['route']) : null,
            'address_line' => $doc['address']['addressLine'] ?? null,
            'city' => $doc['address']['city'] ?? null,
            'state' => $doc['address']['state'] ?? null,
            'pincode' => self::str($doc['address']['pincode'] ?? null),
        ]);
        $user->role = $role;
        $user->forceFill([
            'legacy_id' => (string) $doc['_id'],
            'disabled' => (bool) ($doc['disabled'] ?? false),
            'deleted' => (bool) ($doc['deleted'] ?? false),
            'last_login_at' => self::date($doc['lastLogin'] ?? null),
            'created_at' => self::date($doc['createdAt'] ?? null) ?? now(),
            'updated_at' => self::date($doc['updatedAt'] ?? null) ?? now(),
        ]);
        $user->timestamps = false;
        $user->save();
        $user->timestamps = true;

        // Written directly so the `hashed` cast does not re-hash bcrypt values.
        if (! empty($doc['password'])) {
            $hash = (string) $doc['password'];
            $hash = str_starts_with($hash, '$2b$') ? '$2y$'.substr($hash, 4) : $hash;
            if (! str_starts_with($hash, '$2y$') && ! str_starts_with($hash, '$2a$')) {
                $hash = Hash::make($hash); // the Node fallback stored plain text
            }
            DB::table('users')->where('id', $user->id)->update(['password' => $hash]);
        }

        $user->supervisorRoutes()->delete();
        foreach (array_values((array) ($doc['supervisorRoutes'] ?? [])) as $i => $route) {
            if ($route !== null && $route !== '') {
                $user->supervisorRoutes()->firstOrCreate(['route' => RouteValue::normalize($route)], ['position' => $i]);
            }
        }

        if ($role === Role::SubAdmin) {
            $zone = mb_substr((string) self::str($doc['zone'] ?? null), 0, 100);
            // Only fill a missing zone: zones are managed in the app now.
            if ($zone !== '' && $user->zones()->doesntExist()) {
                $user->zones()->attach(Zone::withTrashed()->firstOrCreate(['name' => $zone])->id);
            }
        }

        $this->userIds[(string) $doc['_id']] = $user->id;
        $this->pendingOwners[$user->id] = isset($doc['onboardedBy']) ? (string) $doc['onboardedBy'] : null;

        return $created ? 'created' : 'updated';
    }

    /** @var array<int, string|null> users.id => legacy onboardedBy */
    private array $pendingOwners = [];

    private function linkOnboardedBy(): void
    {
        foreach ($this->pendingOwners as $id => $legacyOwner) {
            $owner = $legacyOwner ? ($this->userIds[$legacyOwner] ?? null) : null;
            $user = User::find($id);
            $user->onboarded_by = $owner; // through the model: the unique ID contains the owner's code
            $user->timestamps = false;
            $user->save();
            if ($legacyOwner && ! $owner) {
                $this->failures[] = ['collection' => 'users', 'id' => (string) User::find($id)?->legacy_id, 'error' => "onboardedBy {$legacyOwner} not found; left empty"];
            }
        }
        $this->pendingOwners = [];
        app(UserManagementService::class)->linkUnassignedVendors();
    }

    // ------------------------------------------------------------ routes

    private function importRoutes(array $doc): string
    {
        $value = RouteValue::normalize($doc['route'] ?? '');
        if ($value === '') {
            throw new \RuntimeException('Empty route');
        }
        $route = CollectionRoute::withTrashed()->where('legacy_id', $doc['_id'])->first();
        if (! $route) {
            $route = CollectionRoute::withTrashed()->where('route', $value)->first() ?? new CollectionRoute;
            if ($route->exists && $route->legacy_id !== null) {
                return 'skipped'; // "20" and 20 stored as two Mongo documents: keep the first
            }
        }
        $created = ! $route->exists;
        $route->forceFill([
            'legacy_id' => (string) $doc['_id'], 'route' => $value,
            'created_at' => self::date($doc['createdAt'] ?? null) ?? now(),
            'updated_at' => self::date($doc['updatedAt'] ?? null) ?? now(),
        ])->save();

        return $created ? 'created' : 'updated';
    }

    // --------------------------------------------------------- reports

    private function importMilkreports(array $doc): string
    {
        $report = MilkReport::withTrashed()->where('legacy_id', (string) $doc['_id'])->first() ?? (new MilkReport)->forceFill(['legacy_id' => (string) $doc['_id']]);
        $created = ! $report->exists;
        $report->forceFill([
            'uploaded_on' => self::date($doc['uploadedOn'] ?? null) ?? self::date($doc['createdAt'] ?? null) ?? now(),
            'uploaded_by' => $this->user($doc['uploadedBy'] ?? null),
            'doc_date' => self::day($doc['docDate'] ?? null) ?? throw new \RuntimeException('Missing docDate'),
            'shift' => (string) ($doc['shift'] ?? ''),
            'vlc_uploader_code' => (string) ($doc['vlcUploaderCode'] ?? ''),
            'vlc_name' => (string) ($doc['vlcName'] ?? ''),
            'milk_weight_ltr' => (float) ($doc['milkWeightLtr'] ?? 0),
            'fat_percentage' => (float) ($doc['fatPercentage'] ?? 0),
            'snf_percentage' => (float) ($doc['snfPercentage'] ?? 0),
            'edited' => (bool) ($doc['edited'] ?? false),
        ] + $this->stamps($doc));
        $report->timestamps = false;
        $report->save();

        $report->history()->delete();
        foreach ((array) ($doc['history'] ?? []) as $h) {
            $report->history()->create([
                'doc_date' => self::day($h['docDate'] ?? null), 'shift' => $h['shift'] ?? null,
                'vlc_uploader_code' => $h['vlcUploaderCode'] ?? null, 'vlc_name' => $h['vlcName'] ?? null,
                'milk_weight_ltr' => $h['milkWeightLtr'] ?? null, 'fat_percentage' => $h['fatPercentage'] ?? null,
                'snf_percentage' => $h['snfPercentage'] ?? null, 'edited_on' => self::date($h['editedOn'] ?? null),
            ]);
        }

        return $created ? 'created' : 'updated';
    }

    private function importSalesreports(array $doc): string
    {
        $report = SalesReport::withTrashed()->where('legacy_id', (string) $doc['_id'])->first() ?? (new SalesReport)->forceFill(['legacy_id' => (string) $doc['_id']]);
        $created = ! $report->exists;
        $report->forceFill([
            'uploaded_on' => self::date($doc['uploadedOn'] ?? null) ?? now(),
            'uploaded_by' => $this->user($doc['uploadedBy'] ?? null),
            'item_code' => (string) ($doc['itemCode'] ?? ''),
            'item_name' => (string) ($doc['itemName'] ?? ''),
            'vlc_uploader_code' => (string) ($doc['vlcUploaderCode'] ?? ''),
            'quantity' => (float) ($doc['quantity'] ?? 0),
            'doc_date' => self::day($doc['docDate'] ?? null) ?? throw new \RuntimeException('Missing docDate'),
            'edited' => (bool) ($doc['edited'] ?? false),
        ] + $this->stamps($doc));
        $report->timestamps = false;
        $report->save();

        $report->history()->delete();
        foreach ((array) ($doc['history'] ?? []) as $h) {
            $report->history()->create([
                'item_code' => $h['itemCode'] ?? null, 'item_name' => $h['itemName'] ?? null,
                'vlc_uploader_code' => $h['vlcUploaderCode'] ?? null, 'quantity' => $h['quantity'] ?? null,
                'doc_date' => self::day($h['docDate'] ?? null), 'edited_on' => self::date($h['editedOn'] ?? null),
            ]);
        }

        return $created ? 'created' : 'updated';
    }

    // ---------------------------------------------------------- assets

    private function importAssetsreports(array $doc): string
    {
        $report = AssetsReport::withTrashed()->where('legacy_id', (string) $doc['_id'])->first() ?? (new AssetsReport)->forceFill(['legacy_id' => (string) $doc['_id']]);
        $created = ! $report->exists;
        $report->forceFill([
            'uploaded_on' => self::date($doc['uploadedOn'] ?? null) ?? now(),
            'uploaded_by' => $this->user($doc['uploadedBy'] ?? null),
            'vlc_code' => (string) ($doc['vlcCode'] ?? throw new \RuntimeException('Missing vlcCode')),
            'rt_no' => trim((string) ($doc['rtNo'] ?? '')),
            'vlc_name' => (string) ($doc['vlcName'] ?? ''),
            'remark' => (string) ($doc['remark'] ?? ''),
            ...$this->quantities($doc),
        ] + $this->stamps($doc));
        $report->timestamps = false;
        $report->save();

        $report->history()->delete();
        foreach ((array) ($doc['history'] ?? []) as $h) {
            $report->history()->create([
                'vlc_name' => self::dash($h['vlcName'] ?? null), 'remark' => self::dash($h['remark'] ?? null),
                'changed_on' => self::date($h['changedOn'] ?? null), ...$this->quantities($h, nullable: true),
            ]);
        }

        return $created ? 'created' : 'updated';
    }

    private function importIssuedassetstosubadmins(array $doc): string
    {
        return $this->importStock(IssuedAsset::class, $doc);
    }

    private function importUsedassetstovendors(array $doc): string
    {
        return $this->importStock(UsedAsset::class, $doc);
    }

    /** @param class-string<IssuedAsset|UsedAsset> $model */
    private function importStock(string $model, array $doc): string
    {
        $subAdmin = $this->user($doc['subAdminId'] ?? null);
        $query = fn () => $model === IssuedAsset::class ? IssuedAsset::withTrashed() : $model::query();
        $row = $query()->where('legacy_id', (string) $doc['_id'])->first()
            ?? $query()->where('sub_admin_id', $subAdmin)->first()
            ?? new $model;
        $created = ! $row->exists;
        $row->forceFill([
            'legacy_id' => (string) $doc['_id'],
            'uploaded_on' => self::date($doc['uploadedOn'] ?? null) ?? now(),
            'uploaded_by' => $this->user($doc['uploadedBy'] ?? null),
            'sub_admin_id' => $subAdmin,
            ...$this->quantities($doc),
        ] + $this->stamps($doc));
        $row->timestamps = false;
        $row->save();

        $row->history()->delete();
        foreach ((array) ($doc['history'] ?? []) as $h) {
            $row->history()->create(['changed_on' => self::date($h['changedOn'] ?? null), ...$this->quantities($h, nullable: true)]);
        }

        return $created ? 'created' : 'updated';
    }

    // --------------------------------------------------- fixed inventory

    private function importFixedInventories(array $doc): string
    {
        $subAdmin = $this->user($doc['subAdminId'] ?? null);
        $inv = FixedInventory::where('legacy_id', (string) $doc['_id'])->first()
            ?? FixedInventory::where('sub_admin_id', $subAdmin)->first()
            ?? new FixedInventory;
        $created = ! $inv->exists;
        $inv->forceFill([
            'legacy_id' => (string) $doc['_id'],
            'sub_admin_id' => $subAdmin,
            'uploaded_file_name' => (string) ($doc['uploadedFileName'] ?? ''),
            'uploaded_rows' => self::plain($doc['uploadedRows'] ?? []),
            'catalog' => array_values((array) ($doc['catalog'] ?? [])),
        ] + $this->stamps($doc));
        $inv->timestamps = false;
        $inv->save();

        $inv->items()->forceDelete();
        foreach ((array) ($doc['items'] ?? []) as $item) {
            $model = $inv->items()->create([
                'item_name' => trim((string) $item['itemName']),
                'issued_quantity' => (int) ($item['issuedQuantity'] ?? 0),
                'used_quantity' => (int) ($item['usedQuantity'] ?? 0),
            ]);
            foreach ((array) ($item['history'] ?? []) as $h) {
                $model->history()->create([
                    'action' => in_array($h['action'] ?? '', ['ISSUED', 'UPDATED', 'USED', 'DELETED'], true) ? $h['action'] : 'UPDATED',
                    'quantity' => (int) ($h['quantity'] ?? 0),
                    'changed_by' => isset($h['changedBy']) ? ($this->userIds[(string) $h['changedBy']] ?? null) : null,
                    'changed_on' => self::date($h['changedOn'] ?? null) ?? now(),
                    'note' => (string) ($h['note'] ?? ''),
                ]);
            }
        }

        return $created ? 'created' : 'updated';
    }

    private function importMilkVanTimetables(array $doc): string
    {
        $subAdmin = $this->user($doc['subAdminId'] ?? null);
        $tt = MilkVanTimetable::where('legacy_id', (string) $doc['_id'])->first()
            ?? MilkVanTimetable::where('sub_admin_id', $subAdmin)->first()
            ?? new MilkVanTimetable;
        $created = ! $tt->exists;
        $tt->forceFill([
            'legacy_id' => (string) $doc['_id'],
            'sub_admin_id' => $subAdmin,
            'original_file_name' => (string) ($doc['originalFileName'] ?? ''),
            'sheet_name' => (string) ($doc['sheetName'] ?? ''),
            'columns' => array_values((array) ($doc['columns'] ?? [])),
            'uploaded_at' => self::date($doc['uploadedAt'] ?? null),
        ] + $this->stamps($doc));
        $tt->timestamps = false;
        $tt->save();

        $tt->rows()->forceDelete();
        $seen = [];
        foreach (array_values((array) ($doc['rows'] ?? [])) as $i => $row) {
            $route = trim((string) ($row['routeNumber'] ?? ''));
            if ($route === '' || isset($seen[$route])) {
                continue;
            }
            $seen[$route] = true;
            unset($row['routeNumber']);
            $tt->rows()->create(['route_number' => $route, 'position' => $i, 'data' => self::plain($row)]);
        }

        return $created ? 'created' : 'updated';
    }

    // ----------------------------------------------------------- misc

    private function importHistories(array $doc): string
    {
        $h = History::where('legacy_id', (string) $doc['_id'])->first() ?? (new History)->forceFill(['legacy_id' => (string) $doc['_id']]);
        $created = ! $h->exists;
        $h->forceFill([
            'actor_id' => isset($doc['actorId']) ? ($this->userIds[(string) $doc['actorId']] ?? null) : null,
            'actor_role' => $doc['actorRole'] ?? null,
            'action_type' => (string) ($doc['actionType'] ?? 'UNKNOWN'),
            'target_type' => $doc['targetType'] ?? null,
            'target_id' => isset($doc['targetId']) ? (string) $doc['targetId'] : null,
            'details' => self::plain($doc['details'] ?? null),
            'before' => self::plain($doc['before'] ?? null),
            'after' => self::plain($doc['after'] ?? null),
            'message' => $doc['message'] ?? null,
            'sub_admin_id' => isset($doc['subAdminId']) ? ($this->userIds[(string) $doc['subAdminId']] ?? null) : null,
        ] + $this->stamps($doc));
        $h->timestamps = false;
        $h->save();

        return $created ? 'created' : 'updated';
    }

    private function importMaintenances(array $doc): string
    {
        MaintenanceSetting::set((bool) ($doc['isMaintenanceMode'] ?? false));

        return 'updated';
    }

    // -------------------------------------------------------- helpers

    private function user(mixed $legacy): int
    {
        $id = $legacy ? ($this->userIds[(string) $legacy] ?? User::where('legacy_id', (string) $legacy)->value('id')) : null;
        if (! $id) {
            throw new \RuntimeException('Referenced user '.json_encode($legacy).' was not imported');
        }

        return $this->userIds[(string) $legacy] = $id;
    }

    /** @return array<string, int|null> */
    private function quantities(array $doc, bool $nullable = false): array
    {
        $out = [];
        foreach (AssetFields::MAP as $key => $column) {
            $v = $doc[$key] ?? null;
            $out[$column] = ($v === null || $v === '' || $v === '-') ? ($nullable ? null : 0) : max(0, (int) round((float) $v));
        }

        return $out;
    }

    private function stamps(array $doc): array
    {
        return [
            'created_at' => self::date($doc['createdAt'] ?? null) ?? now(),
            'updated_at' => self::date($doc['updatedAt'] ?? null) ?? now(),
        ];
    }

    private static function date(mixed $v): ?CarbonImmutable
    {
        if ($v instanceof DateTimeInterface) {
            return CarbonImmutable::instance($v)->setTimezone(config('app.timezone'));
        }
        if (is_string($v) && $v !== '') {
            return CarbonImmutable::parse($v)->setTimezone(config('app.timezone'));
        }

        return null;
    }

    /** Mongo stored calendar dates as instants; take the date in IST. */
    private static function day(mixed $v): ?string
    {
        return self::date($v)?->toDateString();
    }

    private static function str(mixed $v): ?string
    {
        return $v === null || $v === '' ? null : trim((string) $v);
    }

    private static function dash(mixed $v): ?string
    {
        return $v === null || $v === '-' ? null : (string) $v;
    }

    /** Make Mixed values JSON-safe (dates to ISO strings). */
    private static function plain(mixed $v): mixed
    {
        return match (true) {
            $v instanceof DateTimeInterface => CarbonImmutable::instance($v)->utc()->toIso8601ZuluString('millisecond'),
            is_array($v) => array_map([self::class, 'plain'], $v),
            default => $v,
        };
    }
}
