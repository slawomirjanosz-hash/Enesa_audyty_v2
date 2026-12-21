<?php

use App\Http\Middleware\Authenticate;
use App\Http\Middleware\CheckAccountSecurity;
use App\Http\Middleware\CommitFormDraft;
use App\Http\Middleware\EnforceReadOnlyAccess;
use App\Http\Middleware\EnsureAppModuleEnabled;
use App\Http\Middleware\EnsureClientAdmin;
use App\Http\Middleware\EnsureClientRole;
use App\Http\Middleware\EnsureClientZoneSession;
use App\Http\Middleware\EnsureFullStaffAccess;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureStaffRole;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\LogDocumentDownloads;
use App\Http\Middleware\PreviewUser;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [CheckAccountSecurity::class, LogDocumentDownloads::class, PreviewUser::class, EnforceReadOnlyAccess::class, CommitFormDraft::class]);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnforceReadOnlyAccess::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, CheckAccountSecurity::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, LogDocumentDownloads::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, PreviewUser::class);

        $middleware->alias([
            'auth' => Authenticate::class,
            'client.role' => EnsureClientRole::class,
            'client.admin' => EnsureClientAdmin::class,
            'client.zone.session' => EnsureClientZoneSession::class,
            'staff.role' => EnsureStaffRole::class,
            'full.staff' => EnsureFullStaffAccess::class,
            'superadmin.only' => EnsureSuperAdmin::class,
            'app.module' => EnsureAppModuleEnabled::class,
            'app.permission' => EnsurePermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code', 'cf-turnstile-response', 'api_key', 'username', 'password', 'password_confirmation']);
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if ($response->getStatusCode() !== 419 || $request->expectsJson()) {
                return $response;
            }

            // Discard the expired submission; only a fresh GET may open the login form.
            return redirect()->route('login', [], 303)
                ->withHeaders(['Cache-Control' => 'private, no-store']);
        });
    })->create();
