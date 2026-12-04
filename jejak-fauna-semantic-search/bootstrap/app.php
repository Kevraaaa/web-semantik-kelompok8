<?php

use App\Exceptions\RdfEngineException;
use App\Exceptions\SparqlUnavailableException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Dataset/ontology tidak dapat di-parse oleh mesin RDF (mis. RDFLib/Python gagal).
        $exceptions->render(function (RdfEngineException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => $exception->getMessage()], 503);
            }

            return null;
        });

        // Fuseki aktif tetapi endpoint SPARQL tidak dapat dihubungi.
        $exceptions->render(function (SparqlUnavailableException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'SPARQL service tidak tersedia.',
                    'error' => 'fuseki_unavailable',
                ], 503);
            }

            return null;
        });

        $exceptions->render(function (RdfEngineException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => $exception->getMessage(),
                ], 503);
            }
        });
    })->create();
