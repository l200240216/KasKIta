<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReceiptController extends Controller
{
    public function show(Request $request, Payment $payment): RedirectResponse
    {
        Gate::authorize('view',$payment);

        return $request->user()->role === Role::Bendahara
            ? redirect()->route('bendahara.pembayaran.show',['payment'=>$payment,'modal'=>'receipt'])
            : redirect()->route('anggota.riwayat.show',$payment);
    }
}
