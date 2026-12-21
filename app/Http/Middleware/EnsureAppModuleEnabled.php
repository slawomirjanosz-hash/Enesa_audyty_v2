<?php

namespace App\Http\Middleware;

use App\Models\CompanySettings;
use App\Models\Document;
use App\Services\WorkspaceDocumentSharing;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAppModuleEnabled
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless(
            CompanySettings::moduleIsEnabled($module),
            403,
            'Ten moduł jest wyłączony w konfiguracji aplikacji.'
        );

        $user = $request->user();
        $permission = [
            'dashboard' => 'dashboard.view',
            'orders' => 'orders.view',
            'calendar' => 'calendar.view',
            'crm' => 'crm.view',
            'offers' => 'offers.view',
            'projects' => 'projects.view',
            'audits' => 'audits.view',
            'cylinders' => 'cylinders.view',
            'warehouse' => 'warehouse.view',
            'documents' => 'documents.view',
            'client_zone' => 'client_zone.view',
        ][$module] ?? null;

        $isStaff = $user?->getRoleNames()
            ->contains(fn (string $role) => ! in_array($role, ['client_admin', 'client_user'], true));

        if ($permission && $isStaff) {
            $sharedDocumentDownload = $module === 'documents' && $request->routeIs('documents.download')
                && $request->route('document') instanceof Document
                && app(WorkspaceDocumentSharing::class)->sharedDocument($user, $request->route('document'));
            $hasModulePermission = $user->can($permission)
                || $sharedDocumentDownload
                || ($module === 'crm' && $user->canAny([
                    'crm.tasks.own.manage',
                    'crm.tasks.team.manage',
                ]));
            abort_unless(
                $user->hasRole('superadmin') || $user->can('system.full_access') || $hasModulePermission,
                403,
                'Twoja rola nie ma dostępu do tej zakładki.'
            );
        }

        return $next($request);
    }
}
