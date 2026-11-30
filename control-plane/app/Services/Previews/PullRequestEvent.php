<?php

namespace App\Services\Previews;

use App\Models\PreviewEnvironment;

/**
 * A pull/merge request webhook reduced to what previews need.
 */
final readonly class PullRequestEvent
{
    public const ACTION_DEPLOY = 'deploy';
    public const ACTION_CLOSE  = 'close';
    public const ACTION_IGNORE = 'ignore';

    public function __construct(
        public string $provider,
        public string $action,
        public int $number,
        public string $title,
        public string $branch,
        public ?string $sha,
        public ?string $author,
        public ?string $url,
        /** Head branch lives in a fork: never deploy (anyone could run code on the server). */
        public bool $fromFork,
        public bool $draft,
    ) {}

    /** @param array<string, mixed> $json GitHub `pull_request` webhook body */
    public static function fromGitHub(array $json): ?self
    {
        $pr = $json['pull_request'] ?? null;
        if (! is_array($pr) || ! isset($pr['number'])) {
            return null;
        }

        $headRepo = $pr['head']['repo']['full_name'] ?? null;
        $baseRepo = $pr['base']['repo']['full_name'] ?? null;
        $draft = (bool) ($pr['draft'] ?? false);

        $action = match ($json['action'] ?? '') {
            'opened', 'reopened', 'synchronize', 'ready_for_review' => self::ACTION_DEPLOY,
            'closed', 'converted_to_draft' => self::ACTION_CLOSE,
            default => self::ACTION_IGNORE,
        };

        return new self(
            provider: PreviewEnvironment::PROVIDER_GITHUB,
            action: $action,
            number: (int) $pr['number'],
            title: (string) ($pr['title'] ?? ''),
            branch: (string) ($pr['head']['ref'] ?? ''),
            sha: isset($pr['head']['sha']) ? (string) $pr['head']['sha'] : null,
            author: isset($pr['user']['login']) ? (string) $pr['user']['login'] : null,
            url: isset($pr['html_url']) ? (string) $pr['html_url'] : null,
            fromFork: ! is_string($headRepo) || ! is_string($baseRepo) || strcasecmp($headRepo, $baseRepo) !== 0,
            draft: $draft,
        );
    }

    /** @param array<string, mixed> $json GitLab `merge_request` webhook body */
    public static function fromGitLab(array $json): ?self
    {
        $mr = $json['object_attributes'] ?? null;
        if (! is_array($mr) || ! isset($mr['iid'])) {
            return null;
        }

        $state = (string) ($mr['state'] ?? '');
        $draft = (bool) ($mr['draft'] ?? $mr['work_in_progress'] ?? false);
        $action = match ($mr['action'] ?? '') {
            'open', 'reopen', 'update' => self::ACTION_DEPLOY,
            'close', 'merge' => self::ACTION_CLOSE,
            default => self::ACTION_IGNORE,
        };
        // "update" also fires for title/label edits; only redeploy when new commits arrived.
        if (($mr['action'] ?? '') === 'update' && ! isset($mr['oldrev'])) {
            $action = self::ACTION_IGNORE;
        }
        if (in_array($state, ['closed', 'merged'], true)) {
            $action = self::ACTION_CLOSE;
        }

        $source = $mr['source_project_id'] ?? null;
        $target = $mr['target_project_id'] ?? null;

        return new self(
            provider: PreviewEnvironment::PROVIDER_GITLAB,
            action: $action,
            number: (int) $mr['iid'],
            title: (string) ($mr['title'] ?? ''),
            branch: (string) ($mr['source_branch'] ?? ''),
            sha: isset($mr['last_commit']['id']) ? (string) $mr['last_commit']['id'] : null,
            author: isset($json['user']['username']) ? (string) $json['user']['username'] : null,
            url: isset($mr['url']) ? (string) $mr['url'] : null,
            fromFork: $source === null || $target === null || (int) $source !== (int) $target,
            draft: $draft,
        );
    }
}
