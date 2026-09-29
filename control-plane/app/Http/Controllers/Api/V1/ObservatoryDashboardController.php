<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ObservatoryDashboard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ObservatoryDashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $saved = ObservatoryDashboard::query()
            ->where('user_id', $user->id)
            ->orderByDesc('pinned')
            ->orderBy('name')
            ->get()
            ->map(fn (ObservatoryDashboard $d) => $d->toApiArray())
            ->values()
            ->all();

        return response()->json([
            'presets' => $this->builtinPresets(),
            'dashboards' => $saved,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $this->validatedPayload($request);

        $dashboard = ObservatoryDashboard::query()->create([
            'user_id' => $user->id,
            'name' => $data['name'],
            'kind' => $data['kind'],
            'config' => $data['config'],
            'pinned' => (bool) ($data['pinned'] ?? false),
        ]);

        return response()->json($dashboard->toApiArray(), 201);
    }

    public function update(Request $request, ObservatoryDashboard $dashboard): JsonResponse
    {
        $this->authorizeOwner($request, $dashboard);

        $data = $this->validatedPayload($request, $dashboard->id);

        $dashboard->fill([
            'name' => $data['name'],
            'kind' => $data['kind'],
            'config' => $data['config'],
            'pinned' => (bool) ($data['pinned'] ?? $dashboard->pinned),
        ])->save();

        return response()->json($dashboard->toApiArray());
    }

    public function destroy(Request $request, ObservatoryDashboard $dashboard): JsonResponse
    {
        $this->authorizeOwner($request, $dashboard);
        $dashboard->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function builtinPresets(): array
    {
        return [
            [
                'id' => 'preset-overview',
                'name' => 'All servers',
                'kind' => ObservatoryDashboard::KIND_OVERVIEW,
                'config' => ['path' => '/'],
                'pinned' => true,
                'builtin' => true,
                'updated_at' => null,
            ],
            [
                'id' => 'preset-server',
                'name' => 'This VPS',
                'kind' => ObservatoryDashboard::KIND_SERVER,
                'config' => ['path' => '/servers/:id', 'prefer_last' => true],
                'pinned' => true,
                'builtin' => true,
                'updated_at' => null,
            ],
            [
                'id' => 'preset-compare',
                'name' => 'Compare A vs B',
                'kind' => ObservatoryDashboard::KIND_COMPARE,
                'config' => ['path' => '/compare', 'range' => '24h'],
                'pinned' => true,
                'builtin' => true,
                'updated_at' => null,
            ],
        ];
    }

    /**
     * @return array{name: string, kind: string, config: array<string, mixed>, pinned?: bool}
     */
    private function validatedPayload(Request $request, ?int $ignoreId = null): array
    {
        $userId = $request->user()->id;

        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('observatory_dashboards', 'name')
                    ->where(fn ($q) => $q->where('user_id', $userId))
                    ->ignore($ignoreId),
            ],
            'kind' => ['required', 'string', Rule::in(ObservatoryDashboard::KINDS)],
            'config' => ['required', 'array'],
            'config.path' => ['nullable', 'string', 'max:200'],
            'config.range' => ['nullable', 'string', 'in:1h,6h,24h,7d,30d'],
            'config.refresh_sec' => ['nullable', 'integer', 'in:0,15,30,60'],
            'config.server_id' => ['nullable', 'integer', 'min:1'],
            'config.left_id' => ['nullable', 'integer', 'min:1'],
            'config.right_id' => ['nullable', 'integer', 'min:1'],
            'pinned' => ['nullable', 'boolean'],
        ]);

        $kind = $data['kind'];
        $config = $data['config'];

        $path = match ($kind) {
            ObservatoryDashboard::KIND_OVERVIEW => '/',
            ObservatoryDashboard::KIND_SERVER => isset($config['server_id'])
                ? '/servers/'.(int) $config['server_id']
                : (string) ($config['path'] ?? '/servers'),
            ObservatoryDashboard::KIND_COMPARE => '/compare',
            default => (string) ($config['path'] ?? '/'),
        };

        $normalized = array_filter([
            'path' => $path,
            'range' => $config['range'] ?? null,
            'refresh_sec' => $config['refresh_sec'] ?? null,
            'server_id' => isset($config['server_id']) ? (int) $config['server_id'] : null,
            'left_id' => isset($config['left_id']) ? (int) $config['left_id'] : null,
            'right_id' => isset($config['right_id']) ? (int) $config['right_id'] : null,
        ], static fn ($v) => $v !== null && $v !== '');

        return [
            'name' => $data['name'],
            'kind' => $kind,
            'config' => $normalized,
            'pinned' => $data['pinned'] ?? false,
        ];
    }

    private function authorizeOwner(Request $request, ObservatoryDashboard $dashboard): void
    {
        abort_unless((int) $dashboard->user_id === (int) $request->user()->id, 404);
    }
}
