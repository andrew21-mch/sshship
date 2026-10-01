<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StatusPage;
use App\Models\StatusPageIncident;
use App\Models\StatusPageIncidentUpdate;
use App\Models\StatusPageItem;
use App\Models\StatusPageMaintenance;
use App\Models\StatusPageSubscriber;
use App\Models\UptimeCheck;
use App\Services\StatusPages\StatusPageNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StatusPageApiController extends Controller
{
    public function __construct(
        private readonly StatusPageNotifier $notifier,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $pages = $this->teamAccess($request)
            ->scopeWorkspace(StatusPage::query())
            ->withCount(['items', 'subscribers', 'incidents'])
            ->orderBy('name')
            ->get()
            ->map(fn (StatusPage $p) => $this->pageSummary($p));

        return response()->json(['pages' => $pages]);
    }

    public function store(Request $request): JsonResponse
    {
        $access = $this->teamAccess($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:128'],
            'slug' => ['required', 'string', 'max:64', 'alpha_dash', 'unique:status_pages,slug'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_public' => ['nullable', 'boolean'],
            'uptime_check_ids' => ['nullable', 'array'],
            'uptime_check_ids.*' => ['integer'],
        ]);

        $page = StatusPage::query()->create([
            'user_id' => $request->user()->id,
            'team_id' => $request->user()->current_team_id,
            'name' => $data['name'],
            'slug' => strtolower($data['slug']),
            'description' => $data['description'] ?? null,
            'is_public' => $request->boolean('is_public', true),
            'access_token' => Str::random(40),
        ]);

        $this->syncItems($access, $page, $data['uptime_check_ids'] ?? []);

        return response()->json(['page' => $this->pageDetail($page->fresh(['items.check', 'subscribers', 'maintenances', 'incidents.updates']))], 201);
    }

    public function show(Request $request, StatusPage $statusPage): JsonResponse
    {
        $this->authorizeWorkspaceResourceView($request, $statusPage);
        $statusPage->load(['items.check', 'subscribers', 'maintenances', 'incidents.updates']);

        return response()->json(['page' => $this->pageDetail($statusPage)]);
    }

    public function update(Request $request, StatusPage $statusPage): JsonResponse
    {
        $access = $this->teamAccess($request);
        $this->authorizeWorkspaceResourceManage($request, $statusPage);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:128'],
            'slug' => ['sometimes', 'string', 'max:64', 'alpha_dash', Rule::unique('status_pages', 'slug')->ignore($statusPage->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_public' => ['nullable', 'boolean'],
            'uptime_check_ids' => ['nullable', 'array'],
            'uptime_check_ids.*' => ['integer'],
        ]);

        foreach (['name', 'slug', 'description'] as $key) {
            if (array_key_exists($key, $data)) {
                $statusPage->{$key} = $key === 'slug' ? strtolower((string) $data[$key]) : $data[$key];
            }
        }
        if ($request->exists('is_public')) {
            $statusPage->is_public = $request->boolean('is_public');
        }
        $statusPage->save();

        if (array_key_exists('uptime_check_ids', $data)) {
            $this->syncItems($access, $statusPage, $data['uptime_check_ids'] ?? []);
        }

        return response()->json([
            'page' => $this->pageDetail($statusPage->fresh(['items.check', 'subscribers', 'maintenances', 'incidents.updates'])),
            'status' => 'Status page updated.',
        ]);
    }

    public function destroy(Request $request, StatusPage $statusPage): JsonResponse
    {
        $this->authorizeWorkspaceResourceManage($request, $statusPage);
        $statusPage->delete();

        return response()->json(['status' => 'Status page deleted.']);
    }

    public function storeMaintenance(Request $request, StatusPage $statusPage): JsonResponse
    {
        $this->authorizeWorkspaceResourceManage($request, $statusPage);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:5000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'notify_subscribers' => ['nullable', 'boolean'],
        ]);

        $row = StatusPageMaintenance::query()->create([
            'status_page_id' => $statusPage->id,
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'notify_subscribers' => $request->boolean('notify_subscribers', true),
            'created_by_user_id' => $request->user()->id,
        ]);

        if ($row->notify_subscribers) {
            $this->notifier->notifyMaintenance($statusPage, $row);
        }

        return response()->json(['maintenance' => $this->maintenancePayload($row)], 201);
    }

    public function destroyMaintenance(Request $request, StatusPage $statusPage, StatusPageMaintenance $maintenance): JsonResponse
    {
        $this->authorizeWorkspaceResourceManage($request, $statusPage);
        abort_unless((int) $maintenance->status_page_id === (int) $statusPage->id, 404);
        $maintenance->delete();

        return response()->json(['status' => 'Maintenance removed.']);
    }

    public function storeIncident(Request $request, StatusPage $statusPage): JsonResponse
    {
        $this->authorizeWorkspaceResourceManage($request, $statusPage);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'status' => ['required', 'string', Rule::in(['investigating', 'identified', 'monitoring', 'resolved'])],
            'impact' => ['required', 'string', Rule::in(['none', 'minor', 'major', 'critical'])],
            'body' => ['required', 'string', 'max:5000'],
            'notify_subscribers' => ['nullable', 'boolean'],
        ]);

        $incident = StatusPageIncident::query()->create([
            'status_page_id' => $statusPage->id,
            'title' => $data['title'],
            'status' => $data['status'],
            'impact' => $data['impact'],
            'notify_subscribers' => $request->boolean('notify_subscribers', true),
            'resolved_at' => $data['status'] === 'resolved' ? now() : null,
            'created_by_user_id' => $request->user()->id,
        ]);

        $update = StatusPageIncidentUpdate::query()->create([
            'status_page_incident_id' => $incident->id,
            'status' => $data['status'],
            'body' => $data['body'],
            'notify_subscribers' => $request->boolean('notify_subscribers', true),
            'created_by_user_id' => $request->user()->id,
        ]);

        $this->notifier->notifyIncidentUpdate($statusPage, $incident, $update);

        return response()->json([
            'incident' => $this->incidentPayload($incident->fresh('updates')),
        ], 201);
    }

    public function storeIncidentUpdate(Request $request, StatusPage $statusPage, StatusPageIncident $incident): JsonResponse
    {
        $this->authorizeWorkspaceResourceManage($request, $statusPage);
        abort_unless((int) $incident->status_page_id === (int) $statusPage->id, 404);

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(['investigating', 'identified', 'monitoring', 'resolved'])],
            'body' => ['required', 'string', 'max:5000'],
            'notify_subscribers' => ['nullable', 'boolean'],
        ]);

        $incident->forceFill([
            'status' => $data['status'],
            'resolved_at' => $data['status'] === 'resolved' ? ($incident->resolved_at ?? now()) : null,
        ])->save();

        $update = StatusPageIncidentUpdate::query()->create([
            'status_page_incident_id' => $incident->id,
            'status' => $data['status'],
            'body' => $data['body'],
            'notify_subscribers' => $request->boolean('notify_subscribers', true),
            'created_by_user_id' => $request->user()->id,
        ]);

        $this->notifier->notifyIncidentUpdate($statusPage, $incident, $update);

        return response()->json([
            'incident' => $this->incidentPayload($incident->fresh('updates')),
            'update' => [
                'id' => $update->id,
                'status' => $update->status,
                'body' => $update->body,
                'created_at' => $update->created_at?->toIso8601String(),
            ],
        ]);
    }

    public function destroySubscriber(Request $request, StatusPage $statusPage, StatusPageSubscriber $subscriber): JsonResponse
    {
        $this->authorizeWorkspaceResourceManage($request, $statusPage);
        abort_unless((int) $subscriber->status_page_id === (int) $statusPage->id, 404);
        $subscriber->delete();

        return response()->json(['status' => 'Subscriber removed.']);
    }

    /**
     * @param  list<int|string>  $checkIds
     */
    private function syncItems(\App\Services\TeamAccess $access, StatusPage $page, array $checkIds): void
    {
        $ids = collect($checkIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $allowed = $access->scopeWorkspace(UptimeCheck::query())->whereIn('id', $ids)->pluck('id')->all();

        $page->items()->delete();
        foreach (array_values($allowed) as $i => $checkId) {
            StatusPageItem::query()->create([
                'status_page_id' => $page->id,
                'uptime_check_id' => $checkId,
                'sort_order' => $i,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function pageSummary(StatusPage $page): array
    {
        return [
            'id' => $page->id,
            'name' => $page->name,
            'slug' => $page->slug,
            'is_public' => (bool) $page->is_public,
            'public_url' => $this->notifier->publicUrl($page),
            'items_count' => (int) ($page->items_count ?? $page->items()->count()),
            'subscribers_count' => (int) ($page->subscribers_count ?? $page->subscribers()->count()),
            'incidents_count' => (int) ($page->incidents_count ?? $page->incidents()->count()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function pageDetail(StatusPage $page): array
    {
        return [
            ...$this->pageSummary($page),
            'description' => $page->description,
            'access_token' => $page->is_public ? null : $page->access_token,
            'items' => $page->items->map(fn (StatusPageItem $i) => [
                'uptime_check_id' => $i->uptime_check_id,
                'name' => $i->check?->name,
                'type' => $i->check?->type,
            ])->values()->all(),
            'subscribers' => $page->subscribers->map(fn (StatusPageSubscriber $s) => [
                'id' => $s->id,
                'email' => $s->email,
                'confirmed' => $s->isConfirmed(),
                'confirmed_at' => $s->confirmed_at?->toIso8601String(),
            ])->values()->all(),
            'maintenances' => $page->maintenances->map(fn (StatusPageMaintenance $m) => $this->maintenancePayload($m))->values()->all(),
            'incidents' => $page->incidents->sortByDesc('id')->take(20)->values()->map(fn (StatusPageIncident $i) => $this->incidentPayload($i))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function maintenancePayload(StatusPageMaintenance $m): array
    {
        return [
            'id' => $m->id,
            'title' => $m->title,
            'body' => $m->body,
            'starts_at' => $m->starts_at?->toIso8601String(),
            'ends_at' => $m->ends_at?->toIso8601String(),
            'notify_subscribers' => (bool) $m->notify_subscribers,
            'active' => $m->isActiveAt(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function incidentPayload(StatusPageIncident $i): array
    {
        return [
            'id' => $i->id,
            'title' => $i->title,
            'status' => $i->status,
            'impact' => $i->impact,
            'resolved_at' => $i->resolved_at?->toIso8601String(),
            'created_at' => $i->created_at?->toIso8601String(),
            'updates' => $i->relationLoaded('updates')
                ? $i->updates->map(fn (StatusPageIncidentUpdate $u) => [
                    'id' => $u->id,
                    'status' => $u->status,
                    'body' => $u->body,
                    'created_at' => $u->created_at?->toIso8601String(),
                ])->values()->all()
                : [],
        ];
    }
}
