<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Server;
use App\Services\ServerRemoteFilesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServerFilesController extends Controller
{
    public function index(Request $request, Server $server, ServerRemoteFilesystem $fs)
    {
        $this->authorizeServer($request, $server);

        $roots = $fs->allowedRoots();
        if ($roots === []) {
            return redirect()
                ->route('servers.show', $server)
                ->with('error', 'Remote file browsing is not enabled on this StackPilot instance. Ask your administrator.');
        }

        $default = ServerRemoteFilesystem::normalizePathString($roots[0] ?? '/');
        foreach ($roots as $r) {
            $cand = ServerRemoteFilesystem::normalizePathString(is_string($r) ? $r : '');
            if (! ServerRemoteFilesystem::isPathBlocked($cand)) {
                $default = $cand;
                break;
            }
        }
        $path = ServerRemoteFilesystem::normalizePathString(
            is_string($request->query('path')) ? (string) $request->query('path') : $default
        );
        if (ServerRemoteFilesystem::isPathBlocked($path)) {
            $path = $default;
        }

        return view('servers.files', [
            'title'         => 'Files — '.$server->name,
            'server'        => $server,
            'allowedRoots'  => $roots,
            'initialPath'   => $path,
        ]);
    }

    public function list(Request $request, Server $server, ServerRemoteFilesystem $fs): JsonResponse
    {
        $this->authorizeServer($request, $server);

        $path = ServerRemoteFilesystem::normalizePathString((string) $request->query('path', '/'));
        try {
            $this->assertUnderConfiguredRoots($path, $fs->allowedRoots());
            $this->assertPathNotBlocked($path);
            $result = $fs->listDirectory($server, $path);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage(), 'path' => $path], 422);
        }

        return response()->json(
            array_merge($result, ['path' => $path]),
            $result['ok'] ? 200 : 422
        );
    }

    public function read(Request $request, Server $server, ServerRemoteFilesystem $fs): JsonResponse
    {
        $this->authorizeServer($request, $server);

        $path = ServerRemoteFilesystem::normalizePathString((string) $request->query('path', '/'));
        try {
            $this->assertUnderConfiguredRoots($path, $fs->allowedRoots());
            $this->assertPathNotBlocked($path);
            $result = $fs->readFile($server, $path);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function download(Request $request, Server $server, ServerRemoteFilesystem $fs): StreamedResponse|\Illuminate\Http\Response
    {
        $this->authorizeServer($request, $server);

        $path = ServerRemoteFilesystem::normalizePathString((string) $request->query('path', '/'));
        try {
            $this->assertUnderConfiguredRoots($path, $fs->allowedRoots());
            $this->assertPathNotBlocked($path);
            $result = $fs->readFile($server, $path);
        } catch (RuntimeException $e) {
            return response($e->getMessage(), 422);
        }

        if (! $result['ok']) {
            return response($result['message'] ?? 'Could not read file.', 422);
        }

        $binary = (bool) ($result['binary'] ?? false);
        $payload = (string) ($result['content'] ?? '');
        $raw = $binary ? (base64_decode($payload, true) ?: '') : $payload;
        if ($binary && $raw === '' && $payload !== '') {
            return response('Could not decode file.', 422);
        }

        $filename = basename($path);
        if ($filename === '' || $filename === '/') {
            $filename = 'download';
        }

        return response()->streamDownload(
            static function () use ($raw): void {
                echo $raw;
            },
            $filename,
            [
                'Content-Type' => 'application/octet-stream',
            ]
        );
    }

    public function write(Request $request, Server $server, ServerRemoteFilesystem $fs): JsonResponse
    {
        $this->authorizeServer($request, $server);

        $validated = $request->validate([
            'path'    => ['required', 'string', 'max:4096', 'regex:/^\/.*/'],
            'content' => ['required', 'string', 'max:600000'],
        ]);

        $validated['path'] = ServerRemoteFilesystem::normalizePathString($validated['path']);

        try {
            $this->assertUnderConfiguredRoots($validated['path'], $fs->allowedRoots());
            $this->assertPathNotBlocked($validated['path']);
            $result = $fs->writeFile($server, $validated['path'], $validated['content']);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        if ($result['ok'] ?? false) {
            $this->auditRemoteFile($request, $server, 'server.file.written', ['path' => $validated['path']]);
        }

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function upload(Request $request, Server $server, ServerRemoteFilesystem $fs): JsonResponse
    {
        $this->authorizeServer($request, $server);

        $maxKb = max(1, (int) ceil((int) config('server_remote_files.max_write_bytes', 524_288) / 1024));

        $validated = $request->validate([
            'directory' => ['required', 'string', 'max:4096', 'regex:/^\/.*/'],
            'file'      => ['required', 'file', 'max:'.$maxKb],
        ]);

        $dir = ServerRemoteFilesystem::normalizePathString($validated['directory']);
        $uploaded = $validated['file'];
        try {
            $name = $this->safeUploadBasename($uploaded->getClientOriginalName());
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $dest = $dir === '/' ? '/'.$name : $dir.'/'.$name;
        $dest = ServerRemoteFilesystem::normalizePathString($dest);

        try {
            $this->assertUnderConfiguredRoots($dir, $fs->allowedRoots());
            $this->assertPathNotBlocked($dir);
            $this->assertUnderConfiguredRoots($dest, $fs->allowedRoots());
            $this->assertPathNotBlocked($dest);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $bytes = (string) file_get_contents($uploaded->getRealPath());
        $result = $fs->writeFile($server, $dest, $bytes);

        if ($result['ok'] ?? false) {
            $this->auditRemoteFile($request, $server, 'server.file.uploaded', ['path' => $dest]);
        }

        return response()->json(
            array_merge($result, ['path' => $dest]),
            $result['ok'] ? 200 : 422
        );
    }

    public function mkdir(Request $request, Server $server, ServerRemoteFilesystem $fs): JsonResponse
    {
        $this->authorizeServer($request, $server);

        $validated = $request->validate([
            'parent' => ['required', 'string', 'max:4096', 'regex:/^\/.*/'],
            'name'   => ['required', 'string', 'max:255'],
        ]);

        $parent = ServerRemoteFilesystem::normalizePathString($validated['parent']);
        try {
            $basename = $this->safeUploadBasename($validated['name']);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $full = $parent === '/' ? '/'.$basename : $parent.'/'.$basename;
        $full = ServerRemoteFilesystem::normalizePathString($full);

        try {
            $this->assertUnderConfiguredRoots($parent, $fs->allowedRoots());
            $this->assertPathNotBlocked($parent);
            $this->assertUnderConfiguredRoots($full, $fs->allowedRoots());
            $this->assertPathNotBlocked($full);
            $result = $fs->createDirectory($server, $full);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        if ($result['ok'] ?? false) {
            $this->auditRemoteFile($request, $server, 'server.directory_created', ['path' => $full]);
        }

        return response()->json(
            array_merge($result, ['path' => $full]),
            $result['ok'] ? 200 : 422
        );
    }

    public function destroy(Request $request, Server $server, ServerRemoteFilesystem $fs): JsonResponse
    {
        $this->authorizeServer($request, $server);

        $validated = $request->validate([
            'path' => ['required', 'string', 'max:4096', 'regex:/^\/.*/'],
        ]);
        $path = ServerRemoteFilesystem::normalizePathString($validated['path']);

        try {
            $this->assertUnderConfiguredRoots($path, $fs->allowedRoots());
            $this->assertPathNotBlocked($path);
            $result = $fs->deletePath($server, $path);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        if ($result['ok'] ?? false) {
            $this->auditRemoteFile($request, $server, 'server.file_deleted', ['path' => $path]);
        }

        return response()->json(
            array_merge($result, ['path' => $path]),
            $result['ok'] ? 200 : 422
        );
    }

    public function rename(Request $request, Server $server, ServerRemoteFilesystem $fs): JsonResponse
    {
        $this->authorizeServer($request, $server);

        $validated = $request->validate([
            'from' => ['required', 'string', 'max:4096', 'regex:/^\/.*/'],
            'to'   => ['required', 'string', 'max:4096', 'regex:/^\/.*/'],
        ]);
        $from = ServerRemoteFilesystem::normalizePathString($validated['from']);
        $to = ServerRemoteFilesystem::normalizePathString($validated['to']);

        try {
            $this->assertUnderConfiguredRoots($from, $fs->allowedRoots());
            $this->assertPathNotBlocked($from);
            $this->assertUnderConfiguredRoots($to, $fs->allowedRoots());
            $this->assertPathNotBlocked($to);
            $result = $fs->renamePath($server, $from, $to);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        if ($result['ok'] ?? false) {
            $this->auditRemoteFile($request, $server, 'server.file_renamed', ['from' => $from, 'to' => $to]);
        }

        return response()->json(
            array_merge($result, ['from' => $from, 'to' => $to]),
            $result['ok'] ? 200 : 422
        );
    }

    /**
     * @param  array<string, string>  $meta
     */
    private function auditRemoteFile(Request $request, Server $server, string $event, array $meta): void
    {
        AuditLog::record($event, $server, $meta, $request->user());
    }

    private function authorizeServer(Request $request, Server $server): void
    {
        abort_if($server->user_id !== $request->user()->id, 404);
    }

    /**
     * @param  list<string>  $roots
     */
    private function assertUnderConfiguredRoots(string $path, array $roots): void
    {
        if ($roots === []) {
            throw new RuntimeException('Remote file browsing is not enabled on this StackPilot instance.');
        }
        foreach ($roots as $root) {
            if (ServerRemoteFilesystem::pathMatchesAllowedRoot($path, $root)) {
                return;
            }
        }

        throw new RuntimeException('Path is outside allowed directories.');
    }

    private function assertPathNotBlocked(string $path): void
    {
        if (ServerRemoteFilesystem::isPathBlocked($path)) {
            throw new RuntimeException('This path is hidden in the file browser. Use Terminal for full access.');
        }
    }

    /** @throws RuntimeException */
    private function safeUploadBasename(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = str_replace("\0", '', $name);
        if ($name === '' || $name === '.' || $name === '..') {
            throw new RuntimeException('Invalid file name.');
        }
        if (str_contains($name, '/')) {
            throw new RuntimeException('Invalid file name.');
        }

        return $name;
    }
}
