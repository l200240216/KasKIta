<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Expense;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Tests\TestCase;

class FinancialReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $member;
    private BillingPeriod $nov;
    private BillingPeriod $dec;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-19 12:00:00','Asia/Jakarta'));
        Storage::fake('local');
        $this->admin=User::create(['name'=>'Ratna Uji','email'=>'admin@test.invalid','password'=>'testing-only','role'=>Role::Bendahara]);
        $this->member=User::create(['name'=>'Siti Uji','email'=>'siti@test.invalid','password'=>'testing-only','role'=>Role::Anggota]);
        Member::create(['user_id'=>$this->member->id,'joined_at'=>'2026-01-01','status'=>MemberStatus::Aktif]);
        $this->nov=BillingPeriod::create(['month'=>11,'year'=>2026,'amount'=>150000,'due_date'=>'2026-11-20','created_by'=>$this->admin->id]);
        $this->dec=BillingPeriod::create(['month'=>12,'year'=>2026,'amount'=>200000,'due_date'=>'2026-12-20','created_by'=>$this->admin->id]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function params(): array
    {
        return ['bulan'=>12,'tahun'=>2026];
    }

    private function pay(BillingPeriod $period,string $date,?User $user=null): Payment
    {
        $member=($user??$this->member)->member()->firstOrFail();
        $bill=Bill::create(['billing_period_id'=>$period->id,'member_id'=>$member->id,'amount'=>$period->amount]);
        return Payment::create(['bill_id'=>$bill->id,'amount'=>$bill->amount,'paid_at'=>$date,'method'=>PaymentMethod::TransferBank,'reference_code'=>'REF-REPORT-'.$bill->id,'recorded_by'=>$this->admin->id]);
    }

    private function expense(string $date,int $amount,string $description='Rapat kelompok',bool $hasNote=true): Expense
    {
        $path='receipts/'.uniqid('report-').'.png';
        if ($hasNote) {
            Storage::disk('local')->put($path,file_get_contents(database_path('seeders/fixtures/nota-demo-1.png')));
        }
        return Expense::create(['spent_at'=>$date,'category'=>'konsumsi','description'=>$description,'amount'=>$amount,'receipt_path'=>$path,'receipt_original_name'=>'nota.png','recorded_by'=>$this->admin->id]);
    }

    private function arrangeTransactions(): void
    {
        $this->pay($this->nov,'2026-11-18');
        $this->expense('2026-11-19',25000,'Pengeluaran November');
        $this->pay($this->dec,'2026-12-17');
        $this->expense('2026-12-18',50000,'Pengeluaran Desember');
    }

    public function test_reports_are_only_available_to_treasurer(): void
    {
        foreach (['index','pdf','excel'] as $action) {
            $url=route('bendahara.laporan.'.$action,$this->params());
            $this->get($url)->assertRedirect(route('login'));
        }
        $this->actingAs($this->member);
        foreach (['index','pdf','excel'] as $action) {
            $this->get(route('bendahara.laporan.'.$action,$this->params()))->assertForbidden();
        }
    }

    public function test_report_opening_income_expense_and_closing_match_cash_service(): void
    {
        $this->arrangeTransactions();
        $response=$this->actingAs($this->admin)->get(route('bendahara.laporan.index',$this->params()));
        $response->assertOk()->assertViewHas('report',function ($report) {
            return $report['opening']===125000 && $report['income']===200000 && $report['expense']===50000
                && $report['closing']===275000 && $report['transactions']->count()===2;
        })->assertSee('Rp 125.000')->assertSee('Rp 275.000')->assertSee('Pengeluaran Desember')->assertDontSee('Pengeluaran November');
        $this->get(route('bendahara.dashboard',['periode'=>'2026-12']))
            ->assertViewHas('income',200000)->assertViewHas('expense',50000)->assertViewHas('balance',275000);
    }

    public function test_late_payment_is_included_by_payment_date_not_bill_period(): void
    {
        $this->pay($this->nov,'2026-12-01');
        $report=app(ReportService::class)->monthly(12,2026,$this->admin);
        $this->assertSame(0,$report['opening']);
        $this->assertSame(150000,$report['income']);
        $this->assertStringContainsString('Nov 2026',$report['transactions']->sole()['description']);
        $this->assertSame(0,app(ReportService::class)->monthly(11,2026,$this->admin)['income']);
    }

    public function test_empty_month_preserves_previous_balance_and_still_can_export(): void
    {
        $this->pay($this->nov,'2026-11-19');
        $this->actingAs($this->admin)->get(route('bendahara.laporan.index',$this->params()))
            ->assertOk()->assertViewHas('report',fn ($report)=>$report['opening']===150000 && $report['closing']===150000 && $report['transactions']->isEmpty())
            ->assertSee('Tidak ada transaksi pada periode ini.');
        $this->get(route('bendahara.laporan.pdf',$this->params()))->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->get(route('bendahara.laporan.excel',$this->params()))->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_historical_closing_balance_excludes_subsequent_transactions(): void
    {
        $novPayment = $this->pay($this->nov, '2026-11-30');
        $novExpense = $this->expense('2026-11-30', 25000, 'Pengeluaran November');
        $this->pay($this->dec, '2026-12-01');
        $this->expense('2026-12-01', 50000, 'Pengeluaran Desember');
        // Verify canonical date-only writes; deliberately simulate an older SQLite
        // timestamp on the month boundary so both forms remain included by queries.
        $this->assertSame('2026-11-30', $novPayment->fresh()->getRawOriginal('paid_at'));
        $this->assertSame('2026-11-30', $novExpense->fresh()->getRawOriginal('spent_at'));
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::table('payments')->where('id', $novPayment->id)->update(['paid_at' => '2026-11-30 00:00:00']);
            DB::table('expenses')->where('id', $novExpense->id)->update(['spent_at' => '2026-11-30 00:00:00']);
        }
        $report = app(ReportService::class)->monthly(11, 2026, $this->admin);
        $this->assertSame(150000, $report['income']);
        $this->assertSame(25000, $report['expense']);
        $this->assertSame(125000, $report['closing']);
        $this->assertCount(2, $report['transactions']);
        $dec = app(ReportService::class)->monthly(12, 2026, $this->admin);
        $this->assertSame(125000, $dec['opening']);
        $this->assertSame(275000, $dec['closing']);

        $this->actingAs($this->admin)->get(route('bendahara.dashboard', ['periode'=>'2026-11']))
            ->assertOk()->assertViewHas('income', 150000)->assertViewHas('expense', 25000)
            ->assertViewHas('incomeCount', 1)->assertViewHas('expenseCount', 1);
        $this->get(route('bendahara.pembayaran.index', ['bulan'=>11,'tahun'=>2026]))
            ->assertOk()->assertViewHas('total', 150000)
            ->assertViewHas('payments', fn ($items) => $items->count() === 1);
        $this->get(route('bendahara.pengeluaran.index', ['bulan'=>11,'tahun'=>2026]))
            ->assertOk()->assertViewHas('total', 25000)
            ->assertViewHas('expenses', fn ($items) => $items->count() === 1);
    }

    public function test_report_preview_paginated_but_exports_all_transaction_rows(): void
    {
        for ($i=1;$i<=12;$i++) {
            $this->expense('2026-12-18',1000,'Biaya '.$i,false);
        }
        $this->actingAs($this->admin)->get(route('bendahara.laporan.index',$this->params()))
            ->assertOk()->assertViewHas('items',fn ($items)=>$items->count()===10 && $items->total()===12);
        $this->get(route('bendahara.laporan.index',array_merge($this->params(),['page'=>2])))
            ->assertOk()->assertViewHas('items',fn ($items)=>$items->count()===2 && $items->total()===12);
        $response=$this->get(route('bendahara.laporan.excel',array_merge($this->params(),['page'=>2])))->assertOk();
        $book=$this->readWorkbook($response->getContent());
        try {
            $sheet=$book->getActiveSheet();
            $this->assertSame(12,(int)$sheet->getHighestDataRow()-9);
            $this->assertSame(12000,(int)$sheet->getCell('E21')->getValue());
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function test_pdf_download_and_html_use_the_same_report_data(): void
    {
        $this->arrangeTransactions();
        $report=app(ReportService::class)->monthly(12,2026,$this->admin);
        $html=view('pdf.report',$report)->render();
        $this->assertStringContainsString('Rp 125.000',$html);
        $this->assertStringContainsString('Rp 200.000',$html);
        $this->assertStringContainsString('Rp 50.000',$html);
        $this->assertStringContainsString('Rp 275.000',$html);
        $this->assertStringContainsString('Pengeluaran Desember',$html);
        $response=$this->actingAs($this->admin)->get(route('bendahara.laporan.pdf',$this->params()))
            ->assertOk()->assertHeader('Content-Type','application/pdf')
            ->assertHeader('Content-Disposition','attachment; filename="KasKita-Laporan-2026-12.pdf"');
        $this->assertStringStartsWith('%PDF-',$response->getContent());
        $this->assertGreaterThan(1000,strlen($response->getContent()));
    }

    public function test_excel_download_has_numeric_amounts_and_prevents_formula_injection(): void
    {
        $this->arrangeTransactions();
        $this->expense('2026-12-19',1000,'=2+2');
        $response=$this->actingAs($this->admin)->get(route('bendahara.laporan.excel',$this->params()))
            ->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('Content-Disposition','attachment; filename="KasKita-Laporan-2026-12.xlsx"');
        $this->assertStringStartsWith("PK",$response->getContent());
        $book=$this->readWorkbook($response->getContent());
        try {
            $sheet=$book->getActiveSheet();
            $this->assertSame(125000,(int)$sheet->getCell('B5')->getValue());
            $this->assertSame(200000,(int)$sheet->getCell('B6')->getValue());
            $this->assertSame(51000,(int)$sheet->getCell('E5')->getValue());
            $this->assertSame(274000,(int)$sheet->getCell('E6')->getValue());
            $this->assertSame(DataType::TYPE_NUMERIC,$sheet->getCell('E6')->getDataType());
            $this->assertSame(DataType::TYPE_STRING,$sheet->getCell('B9')->getDataType());
            $this->assertStringStartsWith('=2+2',$sheet->getCell('B9')->getValue());
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function test_invalid_report_period_is_rejected_for_all_formats(): void
    {
        $this->actingAs($this->admin);
        foreach (['index','pdf','excel'] as $action) {
            $this->from(route('bendahara.laporan.index'))->get(route('bendahara.laporan.'.$action,['bulan'=>13,'tahun'=>1999]))
                ->assertRedirect(route('bendahara.laporan.index'))->assertSessionHasErrors(['bulan','tahun']);
        }
    }

    public function test_report_updates_after_correction_and_flags_missing_receipts(): void
    {
        $this->pay($this->dec,'2026-12-17');
        $expense=$this->expense('2026-12-18',50000,'Nota hilang',false);
        $report=app(ReportService::class)->monthly(12,2026,$this->admin);
        $this->assertSame(150000,$report['closing']);
        $this->assertStringContainsString('Nota tidak tersedia',$report['transactions']->first()['description']);
        $expense->update(['amount'=>35000]);
        $this->assertSame(165000,app(ReportService::class)->monthly(12,2026,$this->admin)['closing']);
        $expense->delete();
        $this->assertSame(200000,app(ReportService::class)->monthly(12,2026,$this->admin)['closing']);
    }

    private function readWorkbook(string $bytes): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $directory=storage_path('app/private/report-tmp');
        $path=tempnam($directory,'test-xlsx-');
        try {
            file_put_contents($path,$bytes);
            return (new Xlsx())->load($path);
        } finally {
            @unlink($path);
        }
    }
}
