<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Settings\SettingsStore;
use Illuminate\Http\Request;

class ExecutorSettingsController extends Controller
{
    public function __construct(
        private readonly SettingsStore $settings,
    ) {}

    public function edit()
    {
        $executorUrl = $this->settings->getString('executor.url', null);
        if (! is_string($executorUrl) || $executorUrl === '') {
            $executorUrl = (string) config('executor.url');
        }

        $shared = $this->settings->getString('executor.shared_secret', null);
        if (! is_string($shared) || $shared === '') {
            $shared = (string) config('executor.shared_secret');
        }

        return view('admin.executor-settings', [
            'executorUrl' => rtrim($executorUrl, '/'),
            'sharedSecretSet' => is_string($shared) && $shared !== '',
            'execEnabled' => $this->settings->getBool('executor.exec_enabled', (bool) config('executor.exec_enabled')),
            'allowedSourceCidrs' => (string) $this->settings->getString('executor.allowed_source_cidrs', ''),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'executor_url' => ['required', 'string', 'max:255'],
            'shared_secret' => ['nullable', 'string', 'max:255'],
            'exec_enabled' => ['nullable', 'boolean'],
            'allowed_source_cidrs' => ['nullable', 'string', 'max:1024'],
        ]);

        $updates = [
            'executor.url' => rtrim($data['executor_url'], '/'),
            'executor.exec_enabled' => ($data['exec_enabled'] ?? false) ? 'true' : 'false',
            // This is a Go-executor env var; we store it for copy/paste in the admin UI.
            'executor.allowed_source_cidrs' => ($data['allowed_source_cidrs'] ?? '') !== '' ? $data['allowed_source_cidrs'] : '',
        ];

        // Only update the secret if the admin provided a new one (avoid overwriting with blank).
        if (array_key_exists('shared_secret', $data) && is_string($data['shared_secret']) && $data['shared_secret'] !== '') {
            $updates['executor.shared_secret'] = $data['shared_secret'];
        }

        $this->settings->setMany($updates);

        AuditLog::record('admin.executor_settings.updated', null, [
            'executor_url' => $updates['executor.url'],
            'exec_enabled' => $updates['executor.exec_enabled'],
            'allowed_source_cidrs' => $updates['executor.allowed_source_cidrs'] ?? '',
            'shared_secret_updated' => array_key_exists('executor.shared_secret', $updates),
        ], $request->user());

        return redirect()
            ->route('admin.executor-settings.edit')
            ->with('status', 'Executor settings saved.');
    }
}

