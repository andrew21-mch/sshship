<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportCannedReply;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupportCannedReplyController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $query = SupportCannedReply::query()->orderBy('title');
        if ($q !== '') {
            $ql = mb_strtolower($q);
            $query->where(function ($qq) use ($ql) {
                $qq->whereRaw('LOWER(title) LIKE ?', ['%'.$ql.'%'])
                    ->orWhereRaw('LOWER(body) LIKE ?', ['%'.$ql.'%']);
            });
        }

        return view('admin.support-canned.index', [
            'title' => 'Canned replies',
            'q' => $q,
            'items' => $query->paginate(50)->withQueryString(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:128', Rule::unique('support_canned_replies', 'title')],
            'body' => ['required', 'string', 'max:50000'],
        ]);

        SupportCannedReply::create([
            'title' => trim($data['title']),
            'body' => trim($data['body']),
            'created_by_user_id' => $request->user()?->id,
        ]);

        return back()->with('status', 'Canned reply created.');
    }

    public function destroy(SupportCannedReply $supportCannedReply)
    {
        $supportCannedReply->delete();

        return back()->with('status', 'Canned reply deleted.');
    }
}

