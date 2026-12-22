<form method="GET" action="{{ url()->current() }}" class="app-view-toggle" aria-label="Widok {{ request()->routeIs('orders.*') ? 'zleceń' : (request()->routeIs('projects.*') ? 'projektów' : 'audytów') }}">
    @foreach(request()->except('view') as $key => $value)
        @if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
    @endforeach
    <button type="submit" name="view" value="tiles" class="view-toggle-btn {{ request('view', $defaultView ?? 'tiles') !== 'list' ? 'active' : '' }}" title="Widok kafelków" aria-label="Widok kafelków" aria-pressed="{{ request('view', $defaultView ?? 'tiles') !== 'list' ? 'true' : 'false' }}"><i class="ti ti-layout-grid" aria-hidden="true"></i></button>
    <button type="submit" name="view" value="list" class="view-toggle-btn {{ request('view', $defaultView ?? 'tiles') === 'list' ? 'active' : '' }}" title="Widok tabeli" aria-label="Widok tabeli" aria-pressed="{{ request('view', $defaultView ?? 'tiles') === 'list' ? 'true' : 'false' }}"><i class="ti ti-table" aria-hidden="true"></i></button>
</form>
<style>
.workspace-list-scroll{overflow-x:auto;border:1px solid #e5e1d8;border-radius:12px;background:#fff}.workspace-list{width:100%;border-collapse:collapse;font-size:13px}.workspace-list th,.workspace-list td{padding:13px 15px;text-align:left;border-bottom:1px solid #eceeea}.workspace-list th{background:#f7f8f5;white-space:nowrap}.workspace-list a{color:var(--green);font-weight:700}.workspace-list .date{white-space:nowrap}.workspace-tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(310px,100%),1fr));gap:16px}.workspace-tile{display:block;padding:20px;border:1px solid #e5e1d8;border-radius:12px;background:#fff;color:inherit;text-decoration:none}.workspace-tile:hover{box-shadow:0 8px 24px rgba(20,45,35,.08)}.workspace-tile h2{font-size:17px;margin:8px 0 12px;overflow-wrap:anywhere}.workspace-tile-meta{display:grid;gap:7px;font-size:13px;color:#59665e}.workspace-tile-head{display:flex;gap:10px;justify-content:space-between;font-size:11px;font-weight:800}.workspace-tile-head span{overflow-wrap:anywhere}.workspace-tile-head .badge{background:#eef4ef;color:#24543d;border-radius:999px;padding:4px 9px}.workspace-amount{font-weight:800;color:var(--green);margin-top:14px}.workspace-overdue{color:#b91c1c;font-weight:800}
.workspace-tiles[data-kind="projects"] .workspace-tile{min-width:0;box-sizing:border-box}
.workspace-tiles[data-kind="projects"] .workspace-tile-head{height:24px;align-items:center}
.workspace-tiles[data-kind="projects"] .workspace-tile-head>span:first-child{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.workspace-tiles[data-kind="projects"] .workspace-tile-head .badge{flex-shrink:0;white-space:nowrap}
.workspace-tiles[data-kind="projects"] .workspace-tile h2{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;line-clamp:2;line-height:1.35;height:2.7em;overflow:hidden}
.workspace-tiles[data-kind="projects"] .workspace-tile-meta{grid-template-rows:repeat(4,1.4em);min-width:0;line-height:1.4}
.workspace-tiles[data-kind="projects"] .workspace-tile-meta>span{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.workspace-tiles[data-kind="projects"] .workspace-amount{line-height:1.4;white-space:nowrap}
</style>
