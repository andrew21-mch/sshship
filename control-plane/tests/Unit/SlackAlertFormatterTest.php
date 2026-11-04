<?php

namespace Tests\Unit;

use App\Services\SlackAlertFormatter;
use PHPUnit\Framework\TestCase;

class SlackAlertFormatterTest extends TestCase
{
    public function test_builds_block_kit_payload_with_clear_sections(): void
    {
        $payload = (new SlackAlertFormatter)->payload(
            "CPU is critically high on prod-1\nCPU is at 92%. Your alert fires when it goes above 90%.",
            [
                'title' => 'CPU is critically high on prod-1',
                'body' => 'CPU is at **92%**. Your alert fires when it goes above 90%.',
                'severity' => 'critical',
                'server' => 'prod-1',
                'host' => '192.0.2.10',
                'link' => 'https://sshship.cloud/servers/01ABC',
                'fields' => [
                    'Metric' => 'CPU',
                    'Current' => '92%',
                ],
                'context' => 'server.alert.12',
            ],
        );

        $this->assertArrayHasKey('text', $payload);
        $this->assertArrayHasKey('blocks', $payload);
        $this->assertStringContainsString('CPU is critically high on prod-1', $payload['text']);

        $types = array_column($payload['blocks'], 'type');
        $this->assertSame(['header', 'section', 'section', 'actions', 'context'], $types);

        $this->assertSame('Critical · CPU is critically high on prod-1', $payload['blocks'][0]['text']['text']);
        $this->assertSame('mrkdwn', $payload['blocks'][1]['text']['type']);
        $this->assertStringContainsString('*92%*', $payload['blocks'][1]['text']['text']);
        $this->assertSame('Open in sshship', $payload['blocks'][3]['elements'][0]['text']['text']);
        $this->assertSame('https://sshship.cloud/servers/01ABC', $payload['blocks'][3]['elements'][0]['url']);
        $this->assertStringContainsString('sshship', $payload['blocks'][4]['elements'][0]['text']);
        $this->assertStringContainsString('server.alert.12', $payload['blocks'][4]['elements'][0]['text']);
    }

    public function test_parses_plain_fallback_text_into_title_and_body(): void
    {
        $payload = (new SlackAlertFormatter)->payload(
            "⚠ Alert: web is down\nWe could not reach the site.\nhttps://sshship.cloud/uptime"
        );

        $this->assertSame('Critical · web is down', $payload['blocks'][0]['text']['text']);
        $this->assertStringContainsString('We could not reach the site.', $payload['blocks'][1]['text']['text']);
        $this->assertSame('https://sshship.cloud/uptime', $payload['blocks'][3]['elements'][0]['url']);
    }

    public function test_escapes_slack_mrkdwn_special_characters(): void
    {
        $payload = (new SlackAlertFormatter)->payload(
            "Disk alert\nPath /var <root> & backups",
            [
                'title' => 'Disk alert',
                'body' => 'Path /var <root> & backups',
                'severity' => 'warning',
            ],
        );

        $this->assertStringContainsString('&lt;root&gt;', $payload['blocks'][1]['text']['text']);
        $this->assertStringContainsString('&amp;', $payload['blocks'][1]['text']['text']);
    }

    public function test_recovery_header_prefix(): void
    {
        $payload = (new SlackAlertFormatter)->payload(
            'Memory is back to normal on api',
            [
                'title' => 'Memory is back to normal on api',
                'body' => 'Memory is now at 41%.',
                'severity' => 'recovery',
            ],
        );

        $this->assertSame('Recovered · Memory is back to normal on api', $payload['blocks'][0]['text']['text']);
    }
}
