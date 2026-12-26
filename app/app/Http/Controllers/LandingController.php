<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\Store;
use App\Models\StoreApplication;
use App\Notifications\NewStoreApplicationNotification;
use App\Services\EventLogger;
use App\Support\CurrentStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The public front page of the platform.
 */
class LandingController extends Controller
{
    public function index(Request $request)
    {
        if ($hostStore = Store::resolveFromHost($request->getHost())) {
            CurrentStore::set($hostStore);

            return view('catalog', ['settings' => CurrentStore::settings()->all()]);
        }

        // Only active, public-listed stores a visitor can actually order from.
        $stores = Store::where('active', true)
            ->where('show_on_landing', true)
            ->whereIn('id', DB::table('products')->where('available', true)->select('store_id'))
            ->orderBy('id')
            ->get();

        $settings = DB::table('store_settings')
            ->whereIn('store_id', $stores->modelKeys())
            ->whereIn('key', ['store_tagline', 'logo_path'])
            ->get()
            ->groupBy('store_id')
            ->map(fn ($rows) => $rows->pluck('value', 'key'));

        return view('landing', [
            'stores' => $stores->map(function (Store $store) use ($settings) {
                $logo = $settings[$store->id]['logo_path'] ?? null;

                return [
                    'name' => $store->name,
                    'url' => $store->url(),
                    'tagline' => $settings[$store->id]['store_tagline'] ?? null,
                    'logo' => $logo ? Storage::disk('public')->url($logo) : null,
                ];
            }),
        ]);
    }

    public function apply(Request $request): RedirectResponse
    {
        $digits = preg_replace('/\D/', '', (string) $request->input('whatsapp')) ?? '';
        $request->merge(['whatsapp' => match (true) {
            str_starts_with($digits, '0') => '62'.substr($digits, 1),
            str_starts_with($digits, '8') => '62'.$digits,
            default => $digits,
        }]);

        $validator = validator($request->all(), [
            'store_name' => ['required', 'string', 'max:120'],
            'owner_name' => ['required', 'string', 'max:120'],
            'whatsapp' => ['required', 'regex:/^628[1-9][0-9]{7,11}$/D'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'store_name.required' => 'Isi nama tokomu.',
            'owner_name.required' => 'Isi namamu.',
            'whatsapp.required' => 'Isi nomor WhatsApp yang bisa kami hubungi.',
            'whatsapp.regex' => 'Nomor WhatsApp belum benar. Contoh: 081234567890.',
        ]);
        if ($validator->fails()) {
            return redirect(url('/').'#daftar')->withErrors($validator)->withInput();
        }
        $data = $validator->validated();

        // People leave the hidden field empty; form bots fill it in.
        if (! $request->filled('website')) {
            $application = StoreApplication::firstOrCreate(
                ['whatsapp' => $data['whatsapp'], 'store_name' => $data['store_name'], 'status' => 'new'],
                $data,
            );
            EventLogger::success('platform.application_received', ['subject_type' => 'store_application', 'subject_id' => $application->id]);

            if ($application->wasRecentlyCreated) {
                try {
                    $platformAdmins = Admin::where('is_platform', true)->get();
                    if ($platformAdmins->isNotEmpty()) {
                        Notification::send($platformAdmins, new NewStoreApplicationNotification($application));
                    }
                } catch (Throwable) {
                    // Mail failure must not break public application submission.
                }
            }
        }

        return redirect('/#daftar')->with('applied', $data['store_name']);
    }

    public function pricing()
    {
        return view('pages.pricing', [
            'plans' => config('plans'),
        ]);
    }

    public function faq()
    {
        return view('pages.faq');
    }

    public function terms()
    {
        return view('pages.terms');
    }

    public function privacy()
    {
        return view('pages.privacy');
    }
}
