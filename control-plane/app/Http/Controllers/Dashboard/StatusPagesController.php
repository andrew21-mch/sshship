<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\StatusPage;
use App\Models\StatusPageItem;
use App\Models\UptimeCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class StatusPagesController extends Controller
{
    public function index(Request $request)
    {
        $pages = $this->teamAccess($request)
            ->scopeWorkspace(StatusPage::query())
            ->latest('id')
            ->paginate(15);

        return view('status-pages.index', [
            'title' => 'Status pages',
            'pages' => $pages,
        ]);
    }

    public function create(Request $request)
    {
        abort_unless($this->teamAccess($request)->canManageActiveWorkspace(), 403);

        $checks = $this->teamAccess($request)
            ->scopeWorkspace(UptimeCheck::query())
            ->orderBy('name')
            ->get();

        return view('status-pages.create', [
            'title' => 'New status page',
            'checks' => $checks,
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->teamAccess($request)->canManageActiveWorkspace(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_public' => ['boolean'],
            'check_ids' => ['array'],
            'check_ids.*' => ['integer'],
        ]);

        $slug = Str::slug($data['slug'] ?: $data['name']);
        if ($slug === '') {
            $slug = Str::random(10);
        }
        $base = $slug;
        $i = 2;
        while (StatusPage::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        $page = StatusPage::create([
            'user_id' => $request->user()->id,
            'team_id' => $request->user()->current_team_id,
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'is_public' => (bool) ($data['is_public'] ?? true),
            'access_token' => Str::random(48),
        ]);

        $checkIds = collect($data['check_ids'] ?? [])
            ->unique()
            ->values()
            ->all();

        $checks = $this->teamAccess($request)
            ->scopeWorkspace(UptimeCheck::query())
            ->whereIn('id', $checkIds)
            ->pluck('id')
            ->all();

        foreach (array_values($checks) as $idx => $checkId) {
            StatusPageItem::create([
                'status_page_id' => $page->id,
                'uptime_check_id' => $checkId,
                'sort_order' => $idx,
            ]);
        }

        return redirect()->route('status-pages.edit', $page)->with('status', 'Status page created.');
    }

    public function edit(Request $request, StatusPage $status_page)
    {
        $this->authorizeWorkspaceResourceManage($request, $status_page);

        $status_page->load('items.check');
        $checks = $this->teamAccess($request)
            ->scopeWorkspace(UptimeCheck::query())
            ->orderBy('name')
            ->get();

        return view('status-pages.edit', [
            'title' => 'Edit status page',
            'page' => $status_page,
            'checks' => $checks,
        ]);
    }

    public function update(Request $request, StatusPage $status_page)
    {
        $this->authorizeWorkspaceResourceManage($request, $status_page);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_public' => ['boolean'],
            'check_ids' => ['array'],
            'check_ids.*' => ['integer'],
        ]);

        $status_page->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_public' => (bool) ($data['is_public'] ?? false),
        ]);

        $checkIds = collect($data['check_ids'] ?? [])
            ->unique()
            ->values()
            ->all();

        $checks = $this->teamAccess($request)
            ->scopeWorkspace(UptimeCheck::query())
            ->whereIn('id', $checkIds)
            ->pluck('id')
            ->all();

        $status_page->items()->delete();
        foreach (array_values($checks) as $idx => $checkId) {
            StatusPageItem::create([
                'status_page_id' => $status_page->id,
                'uptime_check_id' => $checkId,
                'sort_order' => $idx,
            ]);
        }

        return back()->with('status', 'Saved.');
    }

    public function destroy(Request $request, StatusPage $status_page)
    {
        $this->authorizeWorkspaceResourceManage($request, $status_page);

        $name = $status_page->name;
        $status_page->delete();

        return redirect()
            ->route('status-pages.index')
            ->with('status', "Status page “{$name}” deleted.");
    }
}
