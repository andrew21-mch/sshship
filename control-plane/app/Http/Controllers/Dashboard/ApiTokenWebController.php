<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ApiTokenWebController extends Controller
{
    public function index(Request $request)
    {
        $tokens = $request->user()->tokens()->latest()->get();

        return view('api-tokens.index', [
            'title'  => 'API tokens',
            'tokens' => $tokens,
        ]);
    }

    /** Available token abilities */
    public const ABILITIES = [
        'read'   => 'Read — view servers, projects, deployments (no changes)',
        'deploy' => 'Deploy — trigger deployments and upload artifacts',
        'admin'  => 'Admin — full access (same as your account)',
    ];

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'     => ['required', 'string', 'max:100'],
            'abilities'=> ['required', 'array', 'min:1'],
            'abilities.*' => ['string', 'in:read,deploy,admin'],
        ]);

        // If admin is selected, grant all abilities; otherwise use the selections
        $abilities = in_array('admin', $data['abilities'], true)
            ? ['*']
            : $data['abilities'];

        $token = $request->user()->createToken($data['name'], $abilities);

        return back()->with('new_token', $token->plainTextToken)
                     ->with('status', 'Token created.');
    }

    public function destroy(Request $request, int $id)
    {
        $request->user()->tokens()->where('id', $id)->delete();

        return back()->with('status', 'Token revoked.');
    }
}
