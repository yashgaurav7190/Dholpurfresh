<?php

use App\OpenApi\ApiDocument;

it('describes every API route, and nothing that no longer exists', function () {
    $routes = array_unique(array_map([ApiDocument::class, 'key'], ApiDocument::routes()));
    $described = array_keys(ApiDocument::catalogue());

    expect(array_values(array_diff($routes, $described)))->toBe([], 'Describe these routes in resources/api-docs/operations.php')
        ->and(array_values(array_diff($described, $routes)))->toBe([], 'Remove these from resources/api-docs/operations.php');
});

it('builds request bodies, permissions and parameters from the code', function () {
    $paths = app(ApiDocument::class)->build('https://example.com')['paths'];
    $vendor = $paths['/api/sub-admin/onboard-vendor']['post'];
    $body = $vendor['requestBody']['content']['application/json']['schema'];

    expect($body['required'])->toContain('vendorId', 'assignedSupervisorId', 'route')
        ->and($vendor['description'])->toContain('vendors.manage', 'Sub Admin')
        ->and($vendor['security'])->toBe([['bearer' => []]])
        ->and($vendor['responses'])->toHaveKeys(['201', '400', '401', '409', '423'])
        ->and($paths['/api/auth/signin-password']['post']['security'])->toBe([])
        ->and($paths['/api/admin/import-vendors']['post']['requestBody']['content'])->toHaveKey('multipart/form-data')
        ->and($paths['/api/records/zones/{id}']['delete']['summary'])->toBe('Delete: zones');
});

it('keeps the documentation closed outside a local machine', function () {
    $this->get('/docs/api')->assertNotFound();
    $this->get('/docs/api.json')->assertNotFound();

    // Switched on but without a password: still closed.
    config(['dholpur.api_docs.enabled' => true, 'dholpur.api_docs.password' => null]);
    $this->get('/docs/api')->assertNotFound();

    config(['dholpur.api_docs.user' => 'docs', 'dholpur.api_docs.password' => 'Op3nSesame']);
    $this->get('/docs/api.json')->assertUnauthorized()->assertHeader('WWW-Authenticate');
    $this->withBasicAuth('docs', 'wrong')->get('/docs/api')->assertUnauthorized();
    $this->withBasicAuth('docs', 'Op3nSesame')->get('/docs/api')->assertOk()->assertSee('swagger-ui');
    $this->withBasicAuth('docs', 'Op3nSesame')->get('/docs/api.json')->assertOk()->assertJsonPath('openapi', '3.0.3');
});

it('is open on a local machine', function () {
    app()->detectEnvironment(fn () => 'local');
    $this->get('/docs/api.json')->assertOk()->assertJsonPath('info.title', 'DholpurFresh API');
});

it('also works with cached routes, where closures are text', function () {
    $route = collect(ApiDocument::routes())->first(fn ($r) => $r->uri() === 'api');
    $route->setAction(['uses' => 'O:55:"Laravel\SerializableClosure\UnsignedSerializableClosure":1:{}'] + $route->getAction());

    expect(app(ApiDocument::class)->build('https://example.com')['paths'])->toHaveKey('/api');
});
