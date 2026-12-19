<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Expense;
use App\Services\ReceiptStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseReceiptController extends Controller
{
    public function show(Expense $expense,ReceiptStorage $receipts): StreamedResponse
    {
        Gate::authorize('view',$expense);
        $info=$receipts->info($expense->receipt_path);
        abort_unless($info,404);

        return Storage::disk('local')->response(
            $info['path'],'nota-'.$expense->id.'.'.$info['extension'],
            [
                'Content-Type'=>$info['mime'],
                'Cache-Control'=>'private, no-store',
                'X-Content-Type-Options'=>'nosniff',
                'X-Frame-Options'=>'SAMEORIGIN',
                'Content-Security-Policy'=>"default-src 'none'; frame-ancestors 'self'; base-uri 'none'",
                'Referrer-Policy'=>'no-referrer',
            ],
            'inline'
        );
    }

    public function preview(Request $request,Expense $expense): RedirectResponse
    {
        Gate::authorize('view',$expense);
        return $request->user()->role === Role::Bendahara
            ? redirect()->route('bendahara.pengeluaran.show',['expense'=>$expense,'modal'=>'receipt'])
            : redirect()->route('anggota.pengeluaran.show',$expense);
    }
}
