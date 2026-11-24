<?php

namespace App\Support;

use App\Models\Project;

/**
 * One place that decides what a project's domain/HTTPS situation is and what to do next.
 * Used by the Domains & HTTPS page and the server page.
 */
final class HttpsState
{
    /**
     * @return array{key: string, label: string, tone: string, action: ?string, url: ?string, domain: ?string}
     */
    public static function for(Project $project): array
    {
        $domain = trim((string) $project->nginx_domain) ?: null;
        $setup = route('projects.show', $project).'#ssl-panel';
        $settings = route('projects.edit', $project);

        $state = match (true) {
            ! $project->nginx_enabled => ['needs_nginx', __('NGINX off'), 'slate', __('Turn on NGINX'), $settings],
            $domain === null => ['no_domain', __('No domain'), 'slate', __('Add domain'), $settings],
            (bool) filter_var(explode(' ', $domain)[0], FILTER_VALIDATE_IP) => ['ip_only', __('IP address only'), 'slate', __('Add a domain'), $settings],
            $project->ssl_setup_status === 'issuing' => ['issuing', __('Setting up…'), 'sky', __('View'), $setup],
            $project->ssl_setup_status === 'failed' => ['failed', __('Setup failed'), 'red', __('Fix'), $setup],
            $project->ssl_enabled && $project->sslStatus() === 'expired' => ['expired', __('Expired'), 'red', __('Renew'), $setup],
            $project->ssl_enabled && $project->sslStatus() === 'expiring' => ['expiring', __('Expiring soon'), 'amber', __('Renew'), $setup],
            (bool) $project->ssl_enabled => ['active', __('HTTPS active'), 'emerald', __('Manage'), $setup],
            default => ['not_set_up', __('HTTP only'), 'amber', __('Set up HTTPS'), $setup],
        };

        return [
            'key' => $state[0],
            'label' => $state[1],
            'tone' => $state[2],
            'action' => $state[3],
            'url' => $state[4],
            'domain' => $domain,
        ];
    }

    public static function badgeClass(string $tone): string
    {
        return match ($tone) {
            'emerald' => 'border-emerald-500/30 bg-emerald-500/10 text-emerald-300',
            'amber' => 'border-amber-500/30 bg-amber-500/10 text-amber-300',
            'red' => 'border-red-500/30 bg-red-500/10 text-red-300',
            'sky' => 'border-sky-500/30 bg-sky-500/10 text-sky-300',
            default => 'border-slate-700 bg-slate-800/50 text-slate-400',
        };
    }
}
