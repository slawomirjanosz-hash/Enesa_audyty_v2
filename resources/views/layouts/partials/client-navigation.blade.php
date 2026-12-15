<nav class="sidebar-nav" data-client-standard-menu>
    <ul>
        <li class="nav-item"><a href="{{ route('client.request-offer') }}" class="nav-link {{ request()->routeIs('client.request*') ? 'active' : '' }}"><i class="ti ti-send" aria-hidden="true"></i> Zapytaj o ofertę</a></li>
        <li class="nav-item"><a href="{{ route('client.board') }}" class="nav-link {{ request()->routeIs('client.board', 'board.mine') ? 'active' : '' }}"><i class="ti ti-layout-kanban" aria-hidden="true"></i> Moja tablica</a></li>
        <li class="nav-item"><a href="{{ route('client.projects.index') }}" class="nav-link {{ request()->routeIs('client.projects.*') ? 'active' : '' }}"><i class="ti ti-briefcase" aria-hidden="true"></i> Projekty</a></li>
    </ul>
</nav>
