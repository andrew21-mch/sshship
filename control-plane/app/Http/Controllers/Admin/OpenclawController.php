<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Openclaw\OpenclawClient;
use App\Services\Settings\SettingsStore;
use Illuminate\Http\Request;

class OpenclawController extends Controller
{
    public function __construct(
        private readonly SettingsStore $settings,
        private readonly OpenclawClient $openclaw,
    ) {}

    public function edit()
    {
        $enabled = $this->settings->getBool('openclaw.enabled', (bool) config('openclaw.enabled'));

        $health = $enabled ? $this->openclaw->health() : ['ok' => false, 'detail' => 'Disabled'];

        return view('admin.openclaw', [
            'enabled' => $enabled,
            'baseUrlSet' => trim((string) config('openclaw.base_url')) !== '',
            'secretSet' => trim((string) config('openclaw.shared_secret')) !== '',
            'health' => $health,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
        ]);

        $enabled = ($data['enabled'] ?? false) ? 'true' : 'false';
        $this->settings->setMany([
            'openclaw.enabled' => $enabled,
        ]);

        AuditLog::record('admin.openclaw.updated', null, [
            'enabled' => $enabled,
        ], $request->user());

        return redirect()
            ->route('admin.openclaw.edit')
            ->with('status', 'OpenClaw settings saved.');
    }
}

