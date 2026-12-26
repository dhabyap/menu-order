<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\EventLogger;
use App\Services\PlanService;
use App\Services\StoreProvisioner;
use App\Support\CurrentStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Lets store owners invite and remove staff members (Owner / Kasir) within plan quota.
 */
class TeamController extends Controller
{
    public function __construct(
        private readonly StoreProvisioner $provisioner,
        private readonly PlanService $plans,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $store = CurrentStore::get();
        $limit = $this->plans->maxAdmins($store);
        $currentCount = Admin::where('store_id', $store->id)->count();

        if ($currentCount >= $limit) {
            return redirect('/admin?tab=pengaturan#tim')->withErrors([
                'team' => "Paket saat ini maksimal {$limit} akun tim. Upgrade paket di tab Paket & Tagihan untuk menambah anggota.",
            ], 'team');
        }

        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $data = $request->validateWithBag('team', [
            'email' => StoreProvisioner::emailRules(),
            'role' => ['required', Rule::in([Admin::ROLE_OWNER, Admin::ROLE_CASHIER])],
        ], StoreProvisioner::messages());

        $password = $this->provisioner->addAdmin($store, $data['email'], $data['role']);

        EventLogger::success('store.team_member_added', [
            'store_id' => $store->id,
            'email' => $data['email'],
            'role' => $data['role'],
        ]);

        return redirect('/admin?tab=pengaturan#tim')
            ->with('team_credentials', [
                'email' => $data['email'],
                'password' => $password,
                'role' => $data['role'] === Admin::ROLE_CASHIER ? 'Kasir' : 'Pemilik',
            ])
            ->with('success', "Akun {$data['email']} ditambahkan.");
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $store = CurrentStore::get();
        $member = Admin::where('store_id', $store->id)->findOrFail($id);

        if ($member->id === $request->user('admin')?->id) {
            return redirect('/admin?tab=pengaturan#tim')->withErrors([
                'team' => 'Tidak bisa menghapus akun Anda sendiri saat sedang login.',
            ], 'team');
        }

        if ($member->isOwner() && Admin::where('store_id', $store->id)->where('role', Admin::ROLE_OWNER)->count() <= 1) {
            return redirect('/admin?tab=pengaturan#tim')->withErrors([
                'team' => 'Toko harus memiliki minimal satu akun Pemilik.',
            ], 'team');
        }

        $email = $member->email;
        $member->delete();

        EventLogger::success('store.team_member_removed', [
            'store_id' => $store->id,
            'email' => $email,
        ]);

        return redirect('/admin?tab=pengaturan#tim')->with('success', "Anggota tim {$email} dihapus.");
    }
}
