<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\AdminAuthService;
use App\Services\EventLogger;
use App\Support\ActiveStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/**
 * Creates additional dashboard accounts ("undangan") and links them to stores.
 */
class AdminAccountController extends Controller
{
    public function __construct(
        private readonly AdminAuthService $adminAuth,
        private readonly ActiveStore $activeStore,
    ) {}

    /**
     * Invite (create) a new admin and attach it to the active store.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190', 'unique:admins,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ]);

        $admin = $this->adminAuth->createAdmin($data['email'], $data['password']);

        DB::table('admin_store')->insertOrIgnore([
            'admin_id' => $admin->id,
            'store_id' => $this->activeStore->id(),
            'role' => 'staff',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        EventLogger::success('admin.invited', [
            'admin_id' => $admin->id,
            'email' => $admin->email,
            'store_id' => $this->activeStore->id(),
            'actor' => auth('admin')->user()?->email,
        ]);

        return back()->with('success', "Akun pengelola {$admin->email} dibuat.");
    }
}
