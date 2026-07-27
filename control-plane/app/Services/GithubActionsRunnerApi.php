<?php

namespace App\Services;

use App\Models\GithubRunner;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GithubActionsRunnerApi
{
    private const API_BASE = 'https://api.github.com';
    private const API_VERSION = '2022-11-28';

    /**
     * @return array{token: string, expires_at?: string}
     */
    public function createRegistrationToken(GithubRunner $runner): array
    {
        return $this->postToken($runner, $runner->registrationApiPath());
    }

    /**
     * @return array{token: string, expires_at?: string}
     */
    public function createRemoveToken(GithubRunner $runner): array
    {
        return $this->postToken($runner, $runner->removeTokenApiPath());
    }

    /**
     * Best-effort lookup of the registered runner id by name.
     */
    public function findRunnerIdByName(GithubRunner $runner): ?int
    {
        try {
            $response = Http::withHeaders($this->headers($runner->github_pat))
                ->acceptJson()
                ->timeout(20)
                ->get(self::API_BASE.$runner->runnersListApiPath(), [
                    'per_page' => 100,
                ]);

            if (! $response->successful()) {
                return null;
            }

            $name = $runner->runner_name;
            foreach ($response->json('runners') ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                if (($row['name'] ?? null) === $name && isset($row['id'])) {
                    return (int) $row['id'];
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * @return array{token: string, expires_at?: string}
     */
    private function postToken(GithubRunner $runner, string $path): array
    {
        $pat = $runner->github_pat;
        if (! is_string($pat) || $pat === '') {
            throw new RuntimeException('GitHub PAT is missing.');
        }

        try {
            $response = Http::withHeaders($this->headers($pat))
                ->acceptJson()
                ->timeout(20)
                ->post(self::API_BASE.$path);
        } catch (RequestException $e) {
            throw new RuntimeException('GitHub API request failed: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            $msg = $response->json('message') ?? $response->body();
            throw new RuntimeException('GitHub API error ('.$response->status().'): '.$msg);
        }

        $token = $response->json('token');
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('GitHub API did not return a registration token.');
        }

        return [
            'token' => $token,
            'expires_at' => is_string($response->json('expires_at') ?? null)
                ? $response->json('expires_at')
                : null,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $pat): array
    {
        return [
            'Authorization' => 'Bearer '.$pat,
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => self::API_VERSION,
            'User-Agent' => 'sshship-github-runners',
        ];
    }
}
