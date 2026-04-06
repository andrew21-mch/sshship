<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Contabo\ContaboClient;
use App\Services\Settings\SettingsStore;
use Illuminate\Http\Request;

class VpsResellerController extends Controller
{
    public function __construct(
        private readonly SettingsStore $settings,
        private readonly ContaboClient $contabo,
    ) {}

    public function edit()
    {
        $enabled = $this->settings->getBool('vps_reseller.enabled', (bool) config('vps_reseller.enabled'));

        $health = $this->contabo->health();

        return view('admin.vps-reseller', [
            'enabled' => $enabled,
            'stripePriceSet' => trim((string) config('vps_reseller.stripe.price_id')) !== '',
            'contaboClientIdSet' => trim((string) config('vps_reseller.contabo.client_id')) !== '',
            'contaboSecretSet' => trim((string) config('vps_reseller.contabo.client_secret')) !== '',
            'contaboUserSet' => trim((string) config('vps_reseller.contabo.api_user')) !== '',
            'contaboPasswordSet' => trim((string) config('vps_reseller.contabo.api_password')) !== '',
            'contaboImageIdSet' => trim((string) config('vps_reseller.contabo.default_image_id')) !== '',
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
            'vps_reseller.enabled' => $enabled,
        ]);

        AuditLog::record('admin.vps_reseller.updated', null, [
            'enabled' => $enabled,
        ], $request->user());

        return redirect()
            ->route('admin.vps-reseller.edit')
            ->with('status', 'VPS reseller settings saved.');
    }
}

