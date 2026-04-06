<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogWebController extends Controller
{
    public const EXPORT_ROW_CAP = 100_000;

    public function index(Request $request)
    {
        $user = $request->user();

        $logs = $this->baseQuery($user)
            ->with('user:id,name')
            ->latest('created_at')
            ->paginate(40);

        return view('audit.index', [
            'title' => 'Audit log',
            'logs'  => $logs,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();

        $filename = 'stackpilot-audit-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($user): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['id', 'created_at', 'event', 'user_id', 'team_id', 'auditable_type', 'auditable_id', 'ip', 'meta_json']);

            $this->baseQuery($user)
                ->orderBy('id')
                ->limit(self::EXPORT_ROW_CAP)
                ->chunkById(500, function ($chunk) use ($out): void {
                    foreach ($chunk as $log) {
                        /** @var AuditLog $log */
                        fputcsv($out, [
                            $log->id,
                            $log->created_at?->toIso8601String(),
                            $log->event,
                            $log->user_id,
                            $log->team_id,
                            $log->auditable_type,
                            $log->auditable_id,
                            $log->ip,
                            $log->meta !== null ? json_encode($log->meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
                        ]);
                    }
                });
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function baseQuery(User $user): Builder
    {
        $teamId = $user->current_team_id;

        return AuditLog::query()
            ->where(function ($q) use ($user, $teamId) {
                $q->where('user_id', $user->id);
                if ($teamId !== null) {
                    $q->orWhere('team_id', $teamId);
                }
            });
    }
}
