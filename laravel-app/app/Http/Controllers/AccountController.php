<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use App\Support\Audit;

class AccountController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isDirector(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'alpha_dash', 'min:3', 'max:40', 'unique:users,username'],
            'email' => ['nullable', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', Password::default(), 'max:200'],
            'role' => ['required', Rule::in(['branch', 'director'])],
            'branch' => ['nullable', Rule::in(array_keys(config('dsr.branches')))],
        ]);
        if ($data['role'] === 'branch') {
            $request->validate(['branch' => ['required', Rule::in(array_keys(config('dsr.branches')))] ]);
        }

        $account = User::create([
            'name' => $data['name'], 'username' => strtolower($data['username']),
            'email' => $data['email'] ?: null, 'password' => Hash::make($data['password']),
            'role' => $data['role'], 'branch' => $data['role'] === 'branch' ? $data['branch'] : null,
            'active' => true, 'email_verified_at' => now(),
        ]);
        Audit::record($request->user()->id, 'user.created', 'user', $account->id, null, ['username'=>$account->username,'role'=>$account->role,'branch'=>$account->branch,'email'=>$account->email]);

        return redirect()->route('dashboard')->with('status', 'Reporting account created. Share its temporary password securely.');
    }

    public function update(Request $request, User $account): RedirectResponse
    {
        abort_unless($request->user()->isDirector(), 403);
        abort_if($account->is($request->user()), 422, 'You cannot deactivate your own account here.');
        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:254', Rule::unique('users', 'email')->ignore($account->id)],
            'active' => ['required', 'boolean'],
            'password' => ['nullable', 'string', Password::default(), 'max:200'],
        ]);
        if (!$data['active'] && $account->isDirector() && User::where('role', 'director')->where('active', true)->count() <= 1) {
            return back()->withErrors(['account' => 'At least one active director account is required.']);
        }
        $before = ['email'=>$account->email,'active'=>$account->active];
        $account->email = $data['email'] ?: null;
        $account->active = (bool) $data['active'];
        if (!empty($data['password'])) $account->password = Hash::make($data['password']);
        $account->save();
        Audit::record($request->user()->id, 'user.updated', 'user', $account->id, $before, ['email'=>$account->email,'active'=>$account->active,'password_reset'=>!empty($data['password'])]);

        return back()->with('status', 'Account updated.');
    }
}
