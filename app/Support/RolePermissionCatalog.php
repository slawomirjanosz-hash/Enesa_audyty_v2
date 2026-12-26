<?php

namespace App\Support;

class RolePermissionCatalog
{
    public const SYSTEM_ROLES = [
        'superadmin', 'admin', 'auditor_senior', 'auditor', 'client_admin', 'client_user',
    ];

    public const PROTECTED_ROLES = ['superadmin', 'client_admin', 'client_user'];

    public static function groups(): array
    {
        return [
            'orders' => ['label' => 'Asystent kancelarii', 'permissions' => [
                'orders.view' => 'Dostęp do własnych zleceń i zadań',
                'orders.create' => 'Tworzenie zleceń',
                'orders.manage' => 'Zarządzanie dostępnymi zleceniami, zespołem i klientami',
                'orders.team.view' => 'Podgląd wszystkich zleceń kancelarii',
                'orders.billing' => 'Stawki i rozliczenia dostępnych zleceń',
                'orders.settings' => 'Ręczne pobieranie poczty (konfiguracja skrzynek i AI tylko dla superadmina)',
            ]],
            'dashboard' => ['label' => 'Dashboard', 'permissions' => [
                'dashboard.view' => 'Wejście do zakładki Dashboard',
                'dashboard.documents.view' => 'Podgląd dokumentów klientów na Dashboardzie',
                'company_reliability.view' => 'Raport wiarygodności firmy — podgląd raportów i statusów (poufne)',
                'company_reliability.create' => 'Raport wiarygodności firmy — sprawdzanie i tworzenie raportów',
                'company_reliability.delete' => 'Raport wiarygodności firmy — trwałe usuwanie raportów',
            ]],
            'calendar' => ['label' => 'Kalendarz', 'permissions' => [
                'calendar.view' => 'Podgląd własnego kalendarza zadań',
                'calendar.team.view' => 'Podgląd kalendarzy wszystkich użytkowników',
            ]],
            'board' => ['label' => 'Moja tablica', 'permissions' => [
                'board.team.view' => 'Podgląd zadań innych użytkowników w dostępnych modułach i projektach (bez prawa edycji)',
            ]],
            'hr' => ['label' => 'HR', 'permissions' => [
                'hr.delegations.view' => 'Dostęp do własnych delegacji i samochodów',
                'hr.leaves.accounting' => 'Księgowość — podgląd wszystkich wniosków urlopowych i decyzji',
                'hr.leaves.view' => 'Dostęp do własnych urlopów i zwolnień L4',
                'hr.attendance.view' => 'Dostęp do własnej listy obecności',
                'hr.vehicles.responsible' => 'Odpowiedzialność za samochody — powiadomienia o terminach i brakujących danych',
                'hr.team.view' => 'Podgląd i zarządzanie danymi HR innych użytkowników',
            ]],
            'crm' => ['label' => 'CRM i dostawcy', 'permissions' => [
                'crm.view' => 'Podgląd CRM, klientów i dostawców',
                'crm.suppliers.create' => 'Dodawanie dostawców (bez zarządzania klientami)',
                'crm.companies.manage' => 'Dodawanie, edycja, archiwizacja i usuwanie firm',
                'crm.leads.manage' => 'Dodawanie i edycja leadów',
                'crm.tasks.own.manage' => 'Zarządzanie własnymi zadaniami CRM',
                'crm.tasks.team.manage' => 'Zarządzanie zadaniami innych użytkowników CRM',
            ]],
            'offers' => ['label' => 'Oferty', 'permissions' => [
                'offers.view' => 'Podgląd przydzielonych ofert i zapytań ofertowych',
                'offers.create' => 'Tworzenie i kopiowanie ofert',
                'offers.edit' => 'Edycja ofert i ich statusów',
                'offers.delete' => 'Usuwanie ofert',
                'offers.prices.view' => 'Podgląd cen w ofertach',
                'offers.templates.manage' => 'Zarządzanie formularzami i szablonami',
                'offers.catalog.manage' => 'Zarządzanie cennikiem usług',
            ]],
            'projects' => ['label' => 'Projekty', 'permissions' => [
                'projects.view' => 'Podgląd zakładki i projektów',
                'projects.create' => 'Tworzenie projektów',
                'projects.edit' => 'Edycja danych projektu',
                'projects.delete' => 'Usuwanie projektów, do których użytkownik ma dostęp',
                'projects.schedule.view' => 'Podgląd harmonogramu i zadań projektu',
                'projects.schedule.manage' => 'Zarządzanie harmonogramem i Ganttem',
                'projects.finances.view' => 'Podgląd finansów projektu',
                'projects.finances.manage' => 'Zarządzanie finansami projektu',
                'projects.requirements.view' => 'Podgląd materiałów i usług projektu',
                'projects.requirements.material_prices.view' => 'Podgląd cen materiałów w projekcie',
                'projects.requirements.service_prices.view' => 'Podgląd cen usług w projekcie',
                'projects.requirements.manage' => 'Zarządzanie materiałami i usługami',
                'projects.documents.view' => 'Podgląd dokumentów projektu',
                'projects.documents.manage' => 'Zarządzanie dokumentami projektu',
                'projects.work_orders.view' => 'Podgląd zleceń realizacji prac (wraz z cenami)',
                'projects.work_orders.manage' => 'Tworzenie i zarządzanie zleceniami realizacji prac (wraz z cenami)',
                'projects.protocols.view' => 'Podgląd protokołów odbioru dostawców (wraz z cenami)',
                'projects.protocols.manage' => 'Tworzenie i edycja protokołów odbioru (wraz z cenami)',
            ]],
            'financial_plans' => ['label' => 'Plan finansowy działu (poufne)', 'permissions' => [
                'financial_plans.view' => 'Podgląd przypisanych planów działu, w tym wynagrodzeń i kosztów samochodów',
                'financial_plans.manage' => 'Tworzenie, edycja i zatwierdzanie przypisanych planów działu, w tym wynagrodzeń',
            ]],
            'audits' => ['label' => 'Audyty', 'permissions' => [
                'audits.view' => 'Podgląd modułu audytów',
                'audits.manage' => 'Tworzenie i edycja audytów',
                'audits.schedule.manage' => 'Zarządzanie harmonogramem i zadaniami audytu (dodawanie, edycja, usuwanie, import)',
                'audits.types.manage' => 'Zarządzanie typami i wersjami audytów',
                'audits.passports.view' => 'Podgląd paszportów energetycznych',
                'audits.passports.manage' => 'Dodawanie, edycja i usuwanie paszportów energetycznych',
            ]],
            'cylinders' => ['label' => 'Przeglądy urządzeń', 'permissions' => [
                'cylinders.view' => 'Podgląd rejestru urządzeń i przeglądów wszystkich klientów wdrożenia',
                'cylinders.manage' => 'Dodawanie i edycja urządzeń oraz zapisywanie przeglądów',
            ]],
            'documents' => ['label' => 'Dokumenty', 'permissions' => [
                'documents.view' => 'Podgląd wszystkich dokumentów',
                'documents.upload' => 'Dodawanie dokumentów',
                'documents.delete' => 'Usuwanie dokumentów',
                'documents.share' => 'Udostępnianie dokumentów i katalogów innym użytkownikom',
            ]],
            'expenses' => ['label' => 'Rozliczenia faktur', 'permissions' => [
                'expenses.use' => 'Własne zakupy i wspólna lista faktur do przypisania; odczyt zdjęcia WZ',
                'expenses.accounting' => 'Księgowość — wszystkie faktury, publikowanie do przypisania i rozliczanie',
            ]],
            'warehouse' => ['label' => 'Magazyn', 'permissions' => [
                'warehouse.view' => 'Podgląd całego magazynu, cen i historii dokumentów firmy',
                'warehouse.manage' => 'Dodawanie, edycja i archiwizacja katalogu magazynu',
                'warehouse.receive' => 'Przyjmowanie towarów do magazynu (PZ)',
                'warehouse.issue' => 'Wydawanie towarów z magazynu (WZ)',
                'warehouse.adjust' => 'Inwentaryzacja i korekty stanu magazynu (KOR)',
            ]],
            'client_zone' => ['label' => 'Strefa klienta', 'permissions' => [
                'client_zone.view' => 'Podgląd i przełączanie na strefę klienta',
                'client_zone.chat.manage' => 'Obsługa wiadomości klientów',
            ]],
            'settings' => ['label' => 'Ustawienia', 'permissions' => [
                'settings.users.view' => 'Podgląd użytkowników',
                'settings.users.manage' => 'Dodawanie, edycja i usuwanie użytkowników',
                'settings.roles.manage' => 'Pełne zarządzanie rolami i uprawnieniami',
                'settings.company.manage' => 'Zarządzanie danymi firmy i modułami',
                'settings.archive.view' => 'Podgląd archiwum',
            ]],
            'activity_log' => ['label' => 'Lista zmian', 'permissions' => [
                'activity_log.view' => 'Podgląd historii zmian i logowań użytkowników',
            ]],
            'internal_applications' => ['label' => 'Aplikacje wewnętrzne', 'description' => 'Domyślnie wyłączone dla pracowników. Administratorzy mają pełny dostęp. Zarządzanie obejmuje również używanie aplikacji.', 'permissions' => [
                'internal_applications.view' => 'Przeglądanie i używanie aplikacji wewnętrznych',
                'internal_applications.manage' => 'Zarządzanie aplikacjami wewnętrznymi — dodawanie, modyfikowanie i usuwanie (obejmuje używanie)',
            ]],
            'advanced' => ['label' => 'Uprawnienia nadrzędne', 'permissions' => [
                'system.full_access' => 'Pełny dostęp operacyjny (pomija szczegółowe ograniczenia)',
                'system.full_read_only' => 'Pełny dostęp tylko do odczytu (wszystkie dane bez możliwości zmian)',
            ]],
        ];
    }

    public static function names(): array
    {
        return collect(self::groups())
            ->flatMap(fn (array $group) => array_keys($group['permissions']))
            ->values()
            ->all();
    }

    public static function readOnlyNames(): array
    {
        return array_values(array_filter(self::names(), fn (string $name): bool => str_ends_with($name, '.view')
            || in_array($name, ['hr.leaves.accounting', 'expenses.use', 'expenses.accounting'], true)));
    }

    public static function roleLabel(string $role): string
    {
        return [
            'superadmin' => 'Super Admin',
            'admin' => 'Administrator',
            'auditor_senior' => 'Starszy audytor',
            'auditor' => 'Audytor',
            'client_admin' => 'Administrator klienta',
            'client_user' => 'Użytkownik klienta',
        ][$role] ?? $role;
    }
}
