<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireStatsAccess;
use App\Services\PlayerStats\StatsReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class StatsController extends Controller
{
    public function show(StatsReport $report): View
    {
        return view('pages.admin.statistiken', ['report' => $report->get()]);
    }

    public function accessForm(Request $request): View|RedirectResponse
    {
        if ((string) config('stats.access_code') === '') {
            abort(404);
        }

        return view('pages.admin.statistiken-zugang');
    }

    public function access(Request $request): RedirectResponse
    {
        $code = (string) config('stats.access_code');
        if ($code === '') {
            abort(404);
        }

        $given = (string) $request->input('code', '');
        if (! hash_equals($code, $given)) {
            return back()->withErrors(['code' => 'Der Code stimmt nicht.']);
        }

        $request->session()->regenerate();
        $request->session()->put(RequireStatsAccess::SESSION_KEY, RequireStatsAccess::fingerprint($code));

        return redirect()->route('admin.statistiken');
    }
}
