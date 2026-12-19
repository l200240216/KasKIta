<?php

namespace App\Http\Controllers;

use App\Services\DashboardSummary;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function bendahara(Request $request, DashboardSummary $summary): View
    {
        $validated = $request->validate([
            'periode' => ['nullable', 'date_format:Y-m', 'regex:/^(20[0-9]{2}|2100)-(0[1-9]|1[0-2])$/'],
        ]);
        $month = isset($validated['periode'])
            ? Carbon::createFromFormat('!Y-m', $validated['periode'])
            : now()->startOfMonth();

        return view('dashboard.bendahara', $summary->bendahara($month));
    }

    public function anggota(Request $request, DashboardSummary $summary): View
    {
        // The authenticated member is the sole source of scoped private information.
        $member = $request->user()->member()->firstOrFail();

        return view('dashboard.anggota', $summary->anggota($member));
    }
}
