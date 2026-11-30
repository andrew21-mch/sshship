<?php

namespace App\Services\Previews;

use App\Models\PreviewEnvironment;

/**
 * Builds the nginx server block for one preview.
 *
 * Placeholders in a custom template: {{host}} {{root}} {{port}} {{name}}.
 * Deliberately no `map` block: the production default vhost already declares
 * $connection_upgrade and a second declaration makes `nginx -t` fail.
 */
class PreviewNginx
{
    public const PLACEHOLDERS = ['{{host}}', '{{root}}', '{{port}}', '{{name}}'];

    public function render(PreviewEnvironment $preview, string $workDir): string
    {
        $project = $preview->project;
        $template = trim((string) $project->preview_nginx_template);
        if ($template === '') {
            $template = trim((string) $project->preview_start_command) === ''
                ? self::staticTemplate()
                : self::proxyTemplate();
        }

        return str_replace(
            self::PLACEHOLDERS,
            [(string) $preview->hostname, $workDir, (string) $preview->port, $preview->slug()],
            $template,
        )."\n";
    }

    /** Used when the project has a start command: everything goes to the app on $PORT. */
    public static function proxyTemplate(): string
    {
        return <<<'NGINX'
server {
    listen 80;
    server_name {{host}};

    add_header X-Robots-Tag "noindex, nofollow" always;

    location / {
        proxy_pass http://127.0.0.1:{{port}};
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection $http_connection;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    access_log /var/log/nginx/{{name}}-access.log;
    error_log  /var/log/nginx/{{name}}-error.log;
}
NGINX;
    }

    /** Used without a start command: serve the built files, never dotfiles (.env, .git). */
    public static function staticTemplate(): string
    {
        return <<<'NGINX'
server {
    listen 80;
    server_name {{host}};

    root {{root}};
    index index.html index.htm;

    add_header X-Robots-Tag "noindex, nofollow" always;

    location ~ /\.(?!well-known) {
        deny all;
    }

    location / {
        try_files $uri $uri/ /index.html;
    }

    access_log /var/log/nginx/{{name}}-access.log;
    error_log  /var/log/nginx/{{name}}-error.log;
}
NGINX;
    }
}
