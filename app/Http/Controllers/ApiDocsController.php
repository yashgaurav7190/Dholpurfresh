<?php

namespace App\Http\Controllers;

use App\OpenApi\ApiDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Swagger UI (/docs/api) and the OpenAPI file (/docs/api.json). Open on a
 * local machine; elsewhere off unless API_DOCS_ENABLED=true and a password is
 * set, and then behind that user name and password.
 */
class ApiDocsController extends Controller
{
    public function page(Request $request): View
    {
        $this->guard($request);

        return view('api-docs');
    }

    public function json(Request $request, ApiDocument $document): JsonResponse
    {
        $this->guard($request);

        return response()->json($document->build(), options: JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function guard(Request $request): void
    {
        if (app()->environment('local')) {
            return;
        }
        $password = (string) config('dholpur.api_docs.password');
        abort_unless(config('dholpur.api_docs.enabled') && $password !== '', 404);

        $valid = hash_equals((string) config('dholpur.api_docs.user'), (string) $request->getUser())
            && hash_equals($password, (string) $request->getPassword());
        abort_unless($valid, 401, 'Sign in to read the API documentation.', ['WWW-Authenticate' => 'Basic realm="API documentation"']);
    }
}
