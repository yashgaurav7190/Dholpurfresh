<?php

namespace App\OpenApi;

use App\Support\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * The OpenAPI 3 document behind Swagger UI (/docs/api). Built from the live
 * routes, their middleware and FormRequests, so it always matches the code;
 * resources/api-docs/operations.php adds the descriptions and
 * resources/api-docs/examples.json real responses (see ApiExamplesTest).
 */
class ApiDocument
{
    private const AREAS = [
        'Sign-in: website', 'Sign-in: mobile app', 'My account', 'Super Admin',
        'Admin: general', 'Admin: team', 'Admin: routes and zones', 'Admin: assets and inventory', 'Admin: queue and schedule',
        'Sub Admin: general', 'Sub Admin: team', 'Sub Admin: milk reports', 'Sub Admin: sales reports', 'Sub Admin: assets', 'Sub Admin: inventory and timetable',
        'Enable, disable, delete, restore', 'Supervisor', 'Vendor', 'System',
    ];

    /** Rate limiters (AppServiceProvider) in words. */
    private const LIMITS = [
        'otp' => '5 requests a minute per email, 20 per IP address',
        'login' => '20 requests a minute per IP address',
        'sensitive' => '10 requests a minute per user',
        'api' => '240 requests a minute per user',
    ];

    private const PATH_PARAMETERS = [
        'id' => 'ID (`_id`) of the record.', 'user' => 'ID (`_id`) of the person.', 'route' => 'ID (`_id`) of the route.',
        'zone' => 'ID (`_id`) of the zone.', 'milkReport' => 'ID (`_id`) of the milk report.', 'salesReport' => 'ID (`_id`) of the sales report.',
        'routeNumber' => 'The RT NO of the row.', 'vendorId' => 'The 6-digit vendor ID (VLC code).', 'role' => 'Role name, e.g. `Admin` or `SubAdmin`.',
        'uuid' => 'UUID of the failed job.',
    ];

    /** Values that make the request examples look real. */
    private const SAMPLES = [
        'name' => 'Ramesh Kumar', 'nickName' => 'Ramesh', 'email' => 'ramesh@example.com', 'phoneNumber' => '9876543210', 'phoneNo' => '9876543210',
        'addressLine' => 'Station Road', 'city' => 'Dholpur', 'state' => 'Rajasthan', 'pincode' => '328001',
        'vendorId' => '290626', 'supervisorId' => '100001', 'assignedSupervisorId' => 12, 'subAdminId' => 5, '_id' => 1, 'route' => 6, 'routes' => [6, 7],
        'supervisorRoutes' => [6, 7], 'zoneIds' => [1], 'role' => 'Admin', 'password' => 'Secret123', 'password_confirmation' => 'Secret123',
        'newPassword' => 'Secret123', 'otp' => '123456', 'passwordOtp' => '123456', 'code' => '123456', 'challengeToken' => 'token-from-sign-in',
        'challengeId' => 'id-from-options', 'credential' => [], 'docDate' => '2026-12-01', 'date' => '2026-12-01', 'shift' => 'Morning', 'vlcUploaderCode' => '290626',
        'vlcCode' => '290626', 'rtNo' => '6', 'vlcName' => 'SANGEETA DEVI', 'milkWeightLtr' => 20.2, 'fatPercentage' => 4.5, 'snfPercentage' => 8.4,
        'itemCode' => 'CF-50', 'itemName' => 'Cattle Feed 50kg', 'quantity' => 2, 'issuedQuantity' => 10, 'note' => 'Given to VLC 290626', 'remark' => '',
        'disabled' => true, 'row' => ['RT NO.' => '6', 'Vehicle No.' => 'RJ11 GA 1234'], 'permissions' => ['profile.view', 'dashboard.sub-admin'], 'defaultMethod' => 'password',
    ];

    /** @return array<string, array{string, string, 2?: string|null, 3?: array<string, mixed>}> */
    public static function catalogue(): array
    {
        return require resource_path('api-docs/operations.php');
    }

    /** Catalogue key of a route: "METHOD path" without api/, records types as *. */
    public static function key(Route $route): string
    {
        $path = trim(Str::after('/'.$route->uri(), '/api'), '/');
        if (isset($route->defaults['type'])) {
            $path = preg_replace('#^records/[^/]+/#', 'records/*/', $path);
        }

        return $route->methods()[0].' '.($path === '' ? '/' : $path);
    }

    /** @return list<Route> */
    public static function routes(): array
    {
        return array_values(array_filter(
            Router::getRoutes()->getRoutes(),
            fn (Route $r) => preg_match('#^api(/|$)#', $r->uri()) === 1,
        ));
    }

    /** @return array<string, mixed> */
    public function build(?string $serverUrl = null): array
    {
        $catalogue = self::catalogue();
        $examples = json_decode((string) file_get_contents(resource_path('api-docs/examples.json')), true) ?? [];
        $paths = [];
        foreach (self::routes() as $route) {
            $key = self::key($route);
            $path = '/'.ltrim($route->uri(), '/');
            $paths[$path][strtolower($route->methods()[0])] = $this->operation(
                $route, $catalogue[$key] ?? ['System', $key], $examples[$key] ?? null,
            );
        }
        ksort($paths);

        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'DholpurFresh API',
                'version' => '1.0.0',
                'description' => (string) file_get_contents(resource_path('api-docs/intro.md')),
            ],
            'servers' => [['url' => rtrim($serverUrl ?? url('/'), '/')]],
            'tags' => array_map(fn ($name) => ['name' => $name], self::AREAS),
            'paths' => $paths,
            'components' => [
                'securitySchemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'The `token` returned by a sign-in call.']],
                'parameters' => ['SubAdminId' => [
                    'name' => 'X-Sub-Admin-Id', 'in' => 'header', 'required' => false, 'schema' => ['type' => 'integer'],
                    'description' => 'Admins only: the Sub Admin to work for. Without it lists show every Sub Admin, and changes that need an owner return 400.',
                ]],
                'schemas' => ['Error' => [
                    'type' => 'object',
                    'example' => ['message' => 'Why the request was refused.', 'error' => 'Why the request was refused.'],
                    'required' => ['message'],
                    'properties' => [
                        'message' => ['type' => 'string'],
                        'error' => ['type' => 'string', 'description' => 'Same text as `message`.'],
                        'errors' => ['type' => 'object', 'description' => 'Validation errors by field.', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                    ],
                ]],
            ],
        ];
    }

    /**
     * @param  array{0: string, 1: string, 2?: string|null, 3?: array<string, mixed>}  $entry
     * @param  array<string, mixed>|null  $example
     * @return array<string, mixed>
     */
    private function operation(Route $route, array $entry, ?array $example): array
    {
        [$tag, $summary] = $entry;
        $options = $entry[3] ?? [];
        $method = $route->methods()[0];
        $middleware = array_values($route->gatherMiddleware());
        $permissions = $this->permissions($middleware);
        $signedIn = in_array('auth:sanctum', $middleware, true);
        $subAdminArea = in_array('sub-admin.resolve', $middleware, true);
        $type = $route->defaults['type'] ?? null;
        $description = $entry[2] ?? null;

        $fields = $this->fields($route) + ($options['body'] ?? []);
        $parameters = $this->pathParameters($route);
        foreach ($options['query'] ?? [] as $name => $query) {
            $parameters[] = $this->queryParameter($name, ...$query);
        }
        if ($method === 'GET') {
            foreach ($this->schema($fields)['properties'] ?? [] as $name => $schema) {
                $parameters[] = ['name' => $name, 'in' => 'query', 'required' => false, 'schema' => $schema];
            }
            $fields = [];
        }
        if ($subAdminArea) {
            $parameters[] = ['$ref' => '#/components/parameters/SubAdminId'];
        }

        $operation = [
            'tags' => [$tag],
            'summary' => str_replace(':type', str_replace('-', ' ', (string) $type), $summary),
            'description' => implode("\n\n", array_filter([$description, $this->access($permissions, $signedIn, $middleware)])),
            'operationId' => Str::camel(strtolower($method).' '.preg_replace('/[^A-Za-z0-9]+/', ' ', Str::after('/'.$route->uri(), '/api/'))),
            'security' => $signedIn ? [['bearer' => []]] : [],
        ];
        if ($parameters !== []) {
            $operation['parameters'] = $parameters;
        }
        if ($fields !== []) {
            $operation['requestBody'] = $this->requestBody($fields);
        }
        $operation['responses'] = $this->responses($options, $example, $signedIn, $permissions, $fields !== [], $route, $subAdminArea || $type !== null, $middleware);

        return $operation;
    }

    /**
     * @param  list<string>  $middleware
     * @return list<string> any one of these is enough
     */
    private function permissions(array $middleware): array
    {
        foreach ($middleware as $name) {
            if (str_starts_with($name, 'permission:')) {
                return explode('|', substr($name, 11));
            }
        }

        return [];
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<string>  $middleware
     */
    private function access(array $permissions, bool $signedIn, array $middleware): string
    {
        $lines = [];
        if (! $signedIn) {
            $lines[] = '**Access:** public';
        } elseif ($permissions === []) {
            $lines[] = '**Access:** any signed-in user';
        } else {
            $roles = array_keys(array_filter(Permissions::defaults(), fn ($granted) => array_intersect($permissions, $granted) !== []));
            $lines[] = '**Permission:** `'.implode('` or `', $permissions).'`';
            $lines[] = '**Roles by default:** '.implode(', ', array_map(fn ($r) => Str::headline($r), $roles));
        }
        foreach ($middleware as $name) {
            if (str_starts_with($name, 'throttle:') && isset(self::LIMITS[substr($name, 9)])) {
                $lines[] = '**Rate limit:** '.self::LIMITS[substr($name, 9)];
            }
        }

        return implode("  \n", $lines);
    }

    /** @return list<array<string, mixed>> */
    private function pathParameters(Route $route): array
    {
        return array_values(array_map(function (string $name) {
            $integer = ! in_array($name, ['routeNumber', 'vendorId', 'role', 'uuid'], true);

            return [
                'name' => $name, 'in' => 'path', 'required' => true,
                'description' => self::PATH_PARAMETERS[$name] ?? '',
                'schema' => match (true) {
                    $integer => ['type' => 'integer'],
                    $name === 'uuid' => ['type' => 'string', 'format' => 'uuid'],
                    default => ['type' => 'string'],
                },
            ];
        }, $route->parameterNames()));
    }

    /** @return array<string, mixed> */
    private function queryParameter(string $name, string $type, string $description, bool $required = false): array
    {
        $schema = match ($type) {
            'date' => ['type' => 'string', 'format' => 'date'],
            'boolean' => ['type' => 'integer', 'enum' => [0, 1]],
            default => ['type' => $type],
        };

        return ['name' => $name, 'in' => 'query', 'required' => $required, 'description' => $description, 'schema' => $schema];
    }

    /**
     * Validation rules of the controller method's FormRequest.
     *
     * @return array<string, mixed>
     */
    private function fields(Route $route): array
    {
        $uses = $route->getAction('uses');
        // A closure has no FormRequest; with cached routes it is a serialized string.
        if (! is_string($uses) || ! class_exists(Str::before($uses, '@'))) {
            return [];
        }
        [$class, $method] = Str::parseCallback($uses, '__invoke');
        foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class)) {
                $rules = [$type->getName()::create('/', $route->methods()[0]), 'rules'];

                return is_callable($rules) ? $rules() : [];
            }
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function requestBody(array $fields): array
    {
        $schema = $this->schema($fields);
        $multipart = false;
        foreach ($schema['properties'] as $property) {
            $multipart = $multipart || ($property['format'] ?? '') === 'binary';
        }
        $content = ['schema' => $schema];
        if (! $multipart) {
            $content['example'] = $this->sample($schema);
        }

        return ['required' => true, 'content' => [$multipart ? 'multipart/form-data' : 'application/json' => $content]];
    }

    /**
     * Laravel rules (or catalogue entries [type, description, required]) to a JSON schema.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function schema(array $fields): array
    {
        $root = ['type' => 'object', 'properties' => []];
        foreach ($fields as $name => $rules) {
            $rules = is_string($rules) ? explode('|', $rules) : $rules;
            $documented = count($rules) >= 2 && is_string($rules[1]) && str_contains($rules[1], ' ') && in_array($rules[0], ['string', 'integer'], true);
            $property = $documented ? ['type' => $rules[0], 'description' => $rules[1]] : $this->property((string) $name, $rules);
            $required = $documented ? ($rules[2] ?? false) : (in_array('required', $rules, true) || in_array('present', $rules, true));

            $node = &$root;
            $segments = explode('.', (string) $name);
            $last = array_pop($segments);
            foreach ($segments as $segment) {
                if ($segment === '*') {
                    $node['items'] ??= ['type' => 'object', 'properties' => []];
                    $node = &$node['items'];
                } else {
                    $node['properties'][$segment] ??= ['type' => 'object', 'properties' => []];
                    $node = &$node['properties'][$segment];
                }
            }
            if ($last === '*') {
                $node['type'] = 'array';
                $node['items'] = $property;
            } else {
                // A parent listed as "array" that has named children is an object.
                $node['type'] = 'object';
                unset($node['items']);
                $node['properties'][$last] = $property;
                if ($required) {
                    $node['required'][] = $last;
                }
                if (in_array('confirmed', $rules, true)) {
                    $node['properties'][$last.'_confirmation'] = ['type' => 'string'];
                    $node['required'][] = $last.'_confirmation';
                }
            }
            unset($node);
        }

        return $root;
    }

    /**
     * @param  array<int, mixed>  $rules
     * @return array<string, mixed>
     */
    private function property(string $name, array $rules): array
    {
        $field = Str::afterLast(Str::replaceLast('.*', '', $name), '.');
        // "Route" fields take text or a number (a closure rule checks it).
        $property = in_array($field, ['route', 'routes', 'supervisorRoutes'], true) && ! in_array('array', $rules, true)
            ? ['oneOf' => [['type' => 'string'], ['type' => 'number']]]
            : ['type' => 'string'];
        $numeric = false;
        foreach ($rules as $rule) {
            if (! is_string($rule)) {
                if (is_object($rule) && class_basename($rule) === 'Password') {
                    $property['minLength'] = 8;
                    $property['description'] = 'At least 8 characters with letters and numbers.';
                }
                if (is_object($rule) && class_basename($rule) === 'WebPanelRole') {
                    $property['enum'] = ['Admin', 'SubAdmin'];
                }

                continue;
            }
            [$rule, $value] = array_pad(explode(':', $rule, 2), 2, '');
            switch ($rule) {
                case 'integer': $property['type'] = 'integer';
                    $numeric = true;
                    break;
                case 'numeric': $property['type'] = 'number';
                    $numeric = true;
                    break;
                case 'boolean': $property['type'] = 'boolean';
                    break;
                case 'array': $property = in_array($field, ['credential', 'row', 'address'], true) ? ['type' => 'object'] : ['type' => 'array', 'items' => ['type' => 'string']];
                    break;
                case 'file': $property['format'] = 'binary';
                    break;
                case 'email': $property['format'] = 'email';
                    break;
                case 'date': case 'date_format': $property['format'] = 'date';
                    break;
                case 'in': $property['enum'] = explode(',', $value);
                    break;
                case 'nullable': $property['nullable'] = true;
                    break;
                case 'mimes': case 'extensions': $property['description'] = 'Allowed: '.str_replace(',', ', ', $value).'. At most '.round(config('dholpur.uploads.max_kb') / 1024).' MB.';
                    break;
                case 'regex': $property['pattern'] = $this->pattern($value);
                    break;
                case 'min': case 'max':
                    if (($property['format'] ?? '') !== 'binary') {
                        $property += [match (true) {
                            $numeric => $rule === 'min' ? 'minimum' : 'maximum',
                            ($property['type'] ?? '') === 'array' => $rule === 'min' ? 'minItems' : 'maxItems',
                            default => $rule === 'min' ? 'minLength' : 'maxLength',
                        } => (int) $value];
                    }
                    break;
                case 'gt': $property += ['minimum' => (int) $value, 'exclusiveMinimum' => true];
                    break;
                case 'required_without': $property['description'] = "Needed when `{$value}` is not sent.";
                    break;
            }
        }
        if ($property === ['type' => 'string'] && $rules !== [] && ! in_array('string', $rules, true) && in_array($field, ['vlcCode', 'rtNo', 'itemCode'], true)) {
            $property['description'] = 'Text or number.';
        }

        return $property;
    }

    private function pattern(string $regex): string
    {
        return str_replace(['\A', '\z'], ['^', '$'], (string) preg_replace('#^/(.*)/[a-z]*$#s', '$1', $regex));
    }

    /** @param array<string, mixed> $schema */
    private function sample(array $schema, string $name = ''): mixed
    {
        if (array_key_exists($name, self::SAMPLES)) {
            $value = self::SAMPLES[$name];
            if (! isset($schema['enum']) || in_array($value, $schema['enum'], true)) {
                return $value === [] ? (object) [] : $value;
            }
        }
        if (isset($schema['enum'])) {
            return $schema['enum'][0];
        }

        return match ($schema['type'] ?? 'string') {
            'object' => (object) $this->samples($schema['properties'] ?? []),
            'array' => [$this->sample($schema['items'] ?? ['type' => 'string'])],
            'integer', 'number' => $schema['minimum'] ?? 1,
            'boolean' => true,
            default => 'text',
        };
    }

    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @return array<string, mixed>
     */
    private function samples(array $properties): array
    {
        $samples = [];
        foreach ($properties as $name => $schema) {
            $samples[$name] = $this->sample($schema, $name);
        }

        return $samples;
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>|null  $example
     * @param  list<string>  $permissions
     * @param  list<string>  $middleware
     * @return array<int|string, mixed>
     */
    private function responses(array $options, ?array $example, bool $signedIn, array $permissions, bool $hasBody, Route $route, bool $maintenance, array $middleware): array
    {
        $success = ['description' => 'Success'];
        if ($example !== null) {
            $success['content'] = ['application/json' => ['schema' => $this->infer($example), 'example' => $example]];
        }
        $errors = [];
        if ($hasBody) {
            $errors[400] = 'Invalid input, or a business rule was broken. `message` says why.';
        }
        if ($signedIn) {
            $errors[401] = 'No token, or it has expired.';
            $errors[403] = $permissions === [] ? 'The account is disabled.' : 'Missing permission, or the account is disabled.';
        }
        if ($route->parameterNames() !== []) {
            $errors[404] = 'Not found, or it belongs to someone else.';
        }
        if ($maintenance) {
            $errors[423] = 'Maintenance mode is on (Admins are not affected).';
        }
        if (collect($middleware)->contains(fn ($m) => str_starts_with($m, 'throttle:'))) {
            $errors[429] = 'Too many requests. Wait and try again.';
        }
        $errors = ($options['errors'] ?? []) + $errors;
        ksort($errors);

        $responses = [(string) ($options['status'] ?? 200) => $success];
        foreach ($errors as $code => $description) {
            $responses[(string) $code] = [
                'description' => $description,
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
            ];
        }

        return $responses;
    }

    /**
     * Schema of a real response.
     *
     * @return array<string, mixed>
     */
    private function infer(mixed $value): array
    {
        return match (true) {
            is_array($value) && array_is_list($value) => ['type' => 'array', 'items' => $value === [] ? (object) [] : $this->infer($value[0])],
            is_array($value) => ['type' => 'object', 'properties' => array_map(fn ($v) => $this->infer($v), $value)],
            is_bool($value) => ['type' => 'boolean'],
            is_int($value) => ['type' => 'integer'],
            is_float($value) => ['type' => 'number'],
            $value === null => ['nullable' => true],
            preg_match('/^\d{4}-\d\d-\d\dT/', $value) === 1 => ['type' => 'string', 'format' => 'date-time'],
            default => ['type' => 'string'],
        };
    }
}
