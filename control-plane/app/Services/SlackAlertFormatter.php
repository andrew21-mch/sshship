<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Build Slack incoming-webhook payloads with Block Kit + mrkdwn.
 *
 * @see https://docs.slack.dev/messaging/sending-messages-using-incoming-webhooks
 * @see https://docs.slack.dev/messaging/formatting-message-text/
 */
final class SlackAlertFormatter
{
    /**
     * @param  array{
     *     title?: string|null,
     *     body?: string|null,
     *     severity?: string|null,
     *     server?: string|null,
     *     host?: string|null,
     *     link?: string|null,
     *     fields?: array<string, string|int|float|null>,
     *     context?: string|null,
     * }  $meta
     * @return array{text: string, blocks: list<array<string, mixed>>}
     */
    public function payload(string $text, array $meta = []): array
    {
        $parsed = $this->parseFallback($text);

        $title = $this->cleanTitle((string) ($meta['title'] ?? $parsed['title']));
        $body = trim((string) ($meta['body'] ?? $parsed['body']));
        $severity = $this->normalizeSeverity((string) ($meta['severity'] ?? $parsed['severity'] ?? 'warning'));
        $server = $this->nullableString($meta['server'] ?? null);
        $host = $this->nullableString($meta['host'] ?? null);
        $link = $this->nullableString($meta['link'] ?? $parsed['link'] ?? null);
        $context = $this->nullableString($meta['context'] ?? null);
        /** @var array<string, string|int|float|null> $extraFields */
        $extraFields = is_array($meta['fields'] ?? null) ? $meta['fields'] : [];

        $fallback = $this->plainFallback($title, $body, $server, $host, $link);
        $header = $this->headerLabel($severity).$title;
        $header = $this->limit($header, 150);

        $blocks = [];

        $blocks[] = [
            'type' => 'header',
            'text' => [
                'type' => 'plain_text',
                'text' => $header,
                'emoji' => true,
            ],
        ];

        if ($body !== '') {
            $blocks[] = [
                'type' => 'section',
                'text' => [
                    'type' => 'mrkdwn',
                    'text' => $this->limit($this->toMrkdwn($body), 2900),
                ],
            ];
        }

        $fields = [];
        $fields[] = $this->field('Severity', $this->severityLabel($severity));
        if ($server) {
            $fields[] = $this->field('Server', $server);
        }
        if ($host) {
            $fields[] = $this->field('Host', $host);
        }
        foreach ($extraFields as $label => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $fields[] = $this->field((string) $label, (string) $value);
            if (count($fields) >= 8) {
                break;
            }
        }
        $fields[] = $this->field('When', Carbon::now('UTC')->format('M j, Y g:i A').' UTC');

        // Slack section fields look best in pairs (max 10).
        $fields = array_slice($fields, 0, 10);
        $blocks[] = [
            'type' => 'section',
            'fields' => $fields,
        ];

        if ($link && filter_var($link, FILTER_VALIDATE_URL)) {
            $blocks[] = [
                'type' => 'actions',
                'elements' => [
                    [
                        'type' => 'button',
                        'text' => [
                            'type' => 'plain_text',
                            'text' => 'Open in sshship',
                            'emoji' => true,
                        ],
                        'url' => $link,
                    ],
                ],
            ];
        }

        $contextBits = ['sshship'];
        if ($context) {
            $contextBits[] = $this->escapeMrkdwn($context);
        }
        $blocks[] = [
            'type' => 'context',
            'elements' => [
                [
                    'type' => 'mrkdwn',
                    'text' => implode(' · ', $contextBits),
                ],
            ],
        ];

        return [
            'text' => $fallback,
            'blocks' => $blocks,
        ];
    }

    /**
     * @return array{title: string, body: string, link: ?string, severity: string}
     */
    private function parseFallback(string $text): array
    {
        $raw = str_replace("\r\n", "\n", trim($text));
        $lines = $raw === '' ? [] : explode("\n", $raw);
        $title = $lines[0] ?? 'Alert';
        $rest = array_slice($lines, 1);
        $body = trim(implode("\n", $rest));

        $link = null;
        if (preg_match('#https?://[^\s<>\]]+#i', $raw, $m)) {
            $link = rtrim($m[0], '.,);');
            $body = trim(str_replace($m[0], '', $body));
        }

        return [
            'title' => $title,
            'body' => $body,
            'link' => $link,
            'severity' => $this->guessSeverity($title.' '.$body),
        ];
    }

    private function cleanTitle(string $title): string
    {
        $title = trim($title);
        $title = preg_replace('/^[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}\s]+/u', '', $title) ?? $title;
        $title = preg_replace('/^(⚠|⚠️|🚨|✅|✔|❌)\s*/u', '', $title) ?? $title;
        $title = preg_replace('/^(Critical|Alert|Warning|Info|Recovered|Recovery|Escalation|Down)\s*:\s*/i', '', $title) ?? $title;

        return trim($title) !== '' ? trim($title) : 'Alert';
    }

    private function headerLabel(string $severity): string
    {
        return match ($severity) {
            'critical' => 'Critical · ',
            'recovery' => 'Recovered · ',
            'info' => '',
            default => 'Warning · ',
        };
    }

    private function severityLabel(string $severity): string
    {
        return match ($severity) {
            'critical' => 'Critical',
            'recovery' => 'Recovered',
            'info' => 'Info',
            default => 'Warning',
        };
    }

    private function normalizeSeverity(string $severity): string
    {
        $s = strtolower(trim($severity));

        return match ($s) {
            'critical', 'error', 'fatal' => 'critical',
            'recovery', 'recovered', 'ok', 'resolved' => 'recovery',
            'info', 'notice' => 'info',
            'warning', 'warn', 'alert' => 'warning',
            default => $this->guessSeverity($severity),
        };
    }

    private function guessSeverity(string $text): string
    {
        $t = strtolower($text);
        if (str_contains($t, 'recover') || str_contains($t, 'back up') || str_contains($t, 'back to normal') || str_contains($t, '✅')) {
            return 'recovery';
        }
        if (str_contains($t, 'critical') || str_contains($t, 'escalat') || str_contains($t, ' is down') || str_contains($t, '🚨')) {
            return 'critical';
        }
        if (str_contains($t, 'info')) {
            return 'info';
        }

        return 'warning';
    }

    private function toMrkdwn(string $text): string
    {
        $text = str_replace("\r\n", "\n", $text);

        // Preserve fenced / inline code, then escape, then restore Slack emphasis.
        $codeSlots = [];
        $text = preg_replace_callback('/```[\s\S]*?```|`[^`\n]+`/', function (array $m) use (&$codeSlots) {
            $key = '§CODE'.count($codeSlots).'§';
            $codeSlots[$key] = $m[0];

            return $key;
        }, $text) ?? $text;

        $text = $this->escapeMrkdwn($text);

        // Markdown bold/italic → Slack mrkdwn (*bold*, _italic_).
        $text = preg_replace('/\*\*(.+?)\*\*/s', '*$1*', $text) ?? $text;
        $text = preg_replace('/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/s', '*$1*', $text) ?? $text;

        // Bullets: leading "- " → "• "
        $text = preg_replace('/^- /m', '• ', $text) ?? $text;

        foreach ($codeSlots as $key => $code) {
            $text = str_replace($key, $code, $text);
        }

        return trim($text);
    }

    private function escapeMrkdwn(string $text): string
    {
        return str_replace(
            ['&', '<', '>'],
            ['&amp;', '&lt;', '&gt;'],
            $text
        );
    }

    /**
     * @return array{type: string, text: string}
     */
    private function field(string $label, string $value): array
    {
        return [
            'type' => 'mrkdwn',
            'text' => '*'.$this->escapeMrkdwn($label)."*\n".$this->escapeMrkdwn($this->limit($value, 200)),
        ];
    }

    private function plainFallback(string $title, string $body, ?string $server, ?string $host, ?string $link): string
    {
        $parts = [$title];
        if ($body !== '') {
            $parts[] = $body;
        }
        if ($server) {
            $parts[] = 'Server: '.$server.($host ? " ({$host})" : '');
        }
        if ($link) {
            $parts[] = $link;
        }

        return $this->limit(implode("\n", $parts), 3000);
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }
        $s = trim((string) $value);

        return $s === '' ? null : $s;
    }

    private function limit(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $max - 1)).'…';
    }
}
