<?php

namespace Tests\Feature;

use App\Enums\MemberStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Expense;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use App\Services\CashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExpenseManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $member;
    private array $temporaryFiles=[];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-18 12:00:00','Asia/Jakarta'));
        Storage::fake('local');
        Storage::fake('public');
        $this->admin=User::create(['name'=>'Bendahara Uji','email'=>'admin@test.invalid','password'=>'testing-only','role'=>Role::Bendahara]);
        $this->member=User::create(['name'=>'Anggota Uji','email'=>'member@test.invalid','password'=>'testing-only','role'=>Role::Anggota]);
        $member=Member::create(['user_id'=>$this->member->id,'joined_at'=>'2026-01-01','status'=>MemberStatus::Aktif]);
        $period=BillingPeriod::create(['month'=>12,'year'=>2026,'amount'=>1000000,'due_date'=>'2026-12-20','created_by'=>$this->admin->id]);
        $bill=Bill::create(['billing_period_id'=>$period->id,'member_id'=>$member->id,'amount'=>$period->amount]);
        Payment::create(['bill_id'=>$bill->id,'amount'=>$bill->amount,'paid_at'=>'2026-12-10','method'=>PaymentMethod::Tunai,'reference_code'=>'REF-FUND-01','recorded_by'=>$this->admin->id]);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            @unlink($file);
        }
        $this->travelBack();
        parent::tearDown();
    }

    private function png(): string
    {
        return file_get_contents(database_path('seeders/fixtures/nota-demo-1.png'));
    }

    private function pdf(): string
    {
        // A small, structurally valid single-page PDF for content validation.
        $objects=[
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>',
        ];
        $pdf="%PDF-1.4\n";
        $offsets=[0];
        foreach ($objects as $index=>$object) {
            $offsets[]=strlen($pdf);
            $pdf.=($index+1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref=strlen($pdf);
        $pdf.="xref\n0 4\n0000000000 65535 f \n";
        foreach (array_slice($offsets,1) as $offset) {
            $pdf.=sprintf("%010d 00000 n \n",$offset);
        }
        return $pdf."trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }

    private function file(string $filename='nota.png',?string $bytes=null): UploadedFile
    {
        $path=tempnam(sys_get_temp_dir(),'kasnota');
        $this->temporaryFiles[]=$path;
        file_put_contents($path,$bytes??$this->png());
        return new UploadedFile($path,$filename,null,null,true);
    }

    private function data(array $overrides=[]): array
    {
        return array_replace(['spent_at'=>'2026-12-16','category'=>'konsumsi','description'=>'Rapat Uji','amount'=>125000,'vendor_name'=>'Warung Uji','invoice_number'=>'INV-UJI-01'],$overrides);
    }

    private function existing(array $overrides=[]): Expense
    {
        $path='receipts/fixture-'.uniqid().'.png';
        Storage::disk('local')->put($path,$this->png());
        return Expense::create($this->data(array_replace(['receipt_path'=>$path,'receipt_original_name'=>'fixture.png','recorded_by'=>$this->admin->id],$overrides)));
    }

    public function test_guest_and_member_cannot_mutate_expenses(): void
    {
        $expense=$this->existing();
        $this->get(route('bendahara.pengeluaran.index'))->assertRedirect(route('login'));
        $this->get(route('anggota.pengeluaran.index'))->assertRedirect(route('login'));
        $this->get(route('nota.show',$expense))->assertRedirect(route('login'));
        $this->actingAs($this->member)->get(route('bendahara.pengeluaran.index'))->assertForbidden();
        $this->post(route('bendahara.pengeluaran.store'),$this->data())->assertForbidden();
        $this->put(route('bendahara.pengeluaran.update',$expense),$this->data())->assertForbidden();
        $this->delete(route('bendahara.pengeluaran.destroy',$expense))->assertForbidden();
        $this->assertDatabaseCount('expenses',1);
    }

    public function test_creating_expense_saves_private_note_changes_balance_and_audits(): void
    {
        $this->actingAs($this->admin)->post(route('bendahara.pengeluaran.store'),$this->data([
            'receipt'=>$this->file(),'recorded_by'=>$this->member->id,'receipt_path'=>'forged',
        ]))->assertRedirect(route('bendahara.pengeluaran.index',['bulan'=>12,'tahun'=>2026]))->assertSessionHasNoErrors();
        $expense=Expense::sole();
        $this->assertSame(125000,$expense->amount);
        $this->assertSame($this->admin->id,(int)$expense->recorded_by);
        $this->assertSame('nota.png',$expense->receipt_original_name);
        $this->assertStringStartsWith('receipts/',$expense->receipt_path);
        Storage::disk('local')->assertExists($expense->receipt_path);
        Storage::disk('public')->assertMissing($expense->receipt_path);
        $this->assertSame($this->png(),Storage::disk('local')->get($expense->receipt_path));
        $this->assertSame(875000,app(CashService::class)->balance());
        $audit=AuditLog::sole();
        $this->assertSame('created',$audit->action);
        $this->assertSame($expense->receipt_path,$audit->new_values['receipt_path']);
    }

    public function test_receipt_is_required_and_type_content_and_size_are_validated(): void
    {
        $this->actingAs($this->admin);
        foreach ([null,$this->file('nota.txt'),$this->file('nota.pdf'),$this->file('nota.png','text only'),$this->file('besar.png',$this->png().str_repeat('x',2*1024*1024))] as $file) {
            $payload=$this->data($file?['receipt'=>$file]:[]);
            $this->post(route('bendahara.pengeluaran.store'),$payload)->assertSessionHasErrors('receipt');
        }
        $this->assertDatabaseCount('expenses',0);
        $this->assertDatabaseCount('audit_logs',0);
        $this->assertSame([],Storage::disk('local')->allFiles('receipts'));
    }

    public function test_invalid_expense_input_is_rejected(): void
    {
        $this->actingAs($this->admin)->post(route('bendahara.pengeluaran.store'),$this->data([
            'spent_at'=>'2026-12-19','category'=>'invalid','description'=>'','amount'=>-100,'receipt'=>$this->file(),
        ]))->assertSessionHasErrors(['spent_at','category','description','amount']);
        $this->assertDatabaseCount('expenses',0);
    }

    public function test_insufficient_balance_rejects_expense_and_cleans_unreferenced_file(): void
    {
        $this->actingAs($this->admin)->post(route('bendahara.pengeluaran.store'),$this->data([
            'amount'=>1000001,'receipt'=>$this->file(),
        ]))->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('expenses',0);
        $this->assertDatabaseCount('audit_logs',0);
        $this->assertSame([],Storage::disk('local')->allFiles('receipts'));
    }

    public function test_edit_without_new_receipt_retains_original_and_accounts_for_old_amount(): void
    {
        $expense=$this->existing();
        $oldPath=$expense->receipt_path;
        $this->actingAs($this->admin)->put(route('bendahara.pengeluaran.update',$expense),$this->data([
            'amount'=>950000,'description'=>'Koreksi',
        ]))->assertRedirect(route('bendahara.pengeluaran.index',['bulan'=>12,'tahun'=>2026]))->assertSessionHasNoErrors();
        $expense->refresh();
        $this->assertSame($oldPath,$expense->receipt_path);
        Storage::disk('local')->assertExists($oldPath);
        $this->assertSame(50000,app(CashService::class)->balance());
        $audit=AuditLog::sole();
        $this->assertSame('updated',$audit->action);
        $this->assertSame(125000,$audit->old_values['amount']);
        $this->assertSame(950000,$audit->new_values['amount']);
    }

    public function test_replacement_note_preserves_old_file_and_failed_replacement_cleans_new_file(): void
    {
        $expense=$this->existing();
        $old=$expense->receipt_path;
        $this->actingAs($this->admin)->put(route('bendahara.pengeluaran.update',$expense),$this->data([
            'receipt'=>$this->file('nota.pdf',$this->pdf()),
        ]))->assertSessionHasNoErrors();
        $expense->refresh();
        $current=$expense->receipt_path;
        $this->assertNotSame($old,$current);
        Storage::disk('local')->assertExists([$old,$current]);
        $this->put(route('bendahara.pengeluaran.update',$expense),$this->data([
            'receipt'=>$this->file('baru.png'),'amount'=>1000001,
        ]))->assertSessionHasErrors('amount');
        $this->assertSame($current,$expense->fresh()->receipt_path);
        $this->assertCount(2,Storage::disk('local')->allFiles('receipts'));
        $this->assertSame($old,AuditLog::sole()->old_values['receipt_path']);
    }

    public function test_deletion_restores_balance_and_preserves_private_audit_note(): void
    {
        $expense=$this->existing();
        $this->actingAs($this->admin)->delete(route('bendahara.pengeluaran.destroy',$expense))->assertRedirect(route('bendahara.pengeluaran.index',['bulan'=>12,'tahun'=>2026]));
        $this->assertDatabaseCount('expenses',0);
        $this->assertSame(1000000,app(CashService::class)->balance());
        Storage::disk('local')->assertExists($expense->receipt_path);
        $audit=AuditLog::sole();
        $this->assertSame('deleted',$audit->action);
        $this->assertSame($expense->receipt_path,$audit->old_values['receipt_path']);
        $this->get(route('nota.show',$expense->id))->assertNotFound();
    }

    public function test_filters_month_and_category_without_changing_summary(): void
    {
        $this->existing();
        $this->existing(['description'=>'Biaya listrik','category'=>'operasional','amount'=>25000]);
        $this->existing(['description'=>'Biaya November','spent_at'=>'2026-11-20','amount'=>30000]);
        $this->actingAs($this->admin)->get(route('bendahara.pengeluaran.index',['bulan'=>12,'tahun'=>2026,'q'=>'Rapat','category'=>'konsumsi']))
            ->assertOk()->assertViewHas('total',150000)->assertViewHas('complete',2)
            ->assertViewHas('expenses',fn($items)=>$items->total()===1);
        $this->actingAs($this->member)->get(route('anggota.pengeluaran.index',['bulan'=>11,'tahun'=>2026]))
            ->assertOk()->assertViewHas('total',30000)->assertSee('Biaya November')->assertDontSee('Rapat Uji')->assertDontSee('Tambah Pengeluaran');
    }

    public function test_active_member_can_preview_and_stream_private_note_but_inactive_member_cannot(): void
    {
        $expense=$this->existing();
        $this->actingAs($this->member)->get(route('nota.preview',$expense))->assertRedirect(route('anggota.pengeluaran.show',$expense));
        $this->get(route('anggota.pengeluaran.show',$expense))->assertOk()->assertSee('Bukti Nota Pengeluaran')->assertSee('Warung Uji');
        $response=$this->get(route('nota.show',$expense))->assertOk()->assertHeader('Content-Type','image/png')->assertHeader('X-Content-Type-Options','nosniff');
        $this->assertSame($this->png(),$response->streamedContent());
        $this->member->member()->update(['status'=>MemberStatus::Nonaktif->value]);
        $this->get(route('nota.show',$expense))->assertRedirect(route('login'));
    }

    public function test_pdf_is_streamed_and_invalid_private_path_is_not_exposed(): void
    {
        $expense=$this->existing();
        Storage::disk('local')->put('receipts/doc.pdf',$this->pdf());
        $expense->update(['receipt_path'=>'receipts/doc.pdf','receipt_original_name'=>'doc.pdf']);
        $response=$this->actingAs($this->admin)->get(route('nota.show',$expense))->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->assertSame($this->pdf(),$response->streamedContent());
        $expense->update(['receipt_path'=>'../.env']);
        $this->get(route('nota.show',$expense))->assertNotFound();
        $this->get(route('bendahara.pengeluaran.show',$expense))->assertOk()->assertSee('Bukti nota tidak ditemukan')->assertDontSee('../.env');
        $this->get(route('bendahara.pengeluaran.index'))->assertViewHas('complete',0);
    }

    public function test_admin_modal_forms_render_and_missing_receipt_must_be_replaced(): void
    {
        $expense=$this->existing();
        $this->actingAs($this->admin)->get(route('bendahara.pengeluaran.index',['modal'=>'create']))->assertOk()->assertSee('Tambah Pengeluaran Kas');
        foreach (['edit'=>'Edit Pengeluaran Kas','delete'=>'Hapus Pengeluaran Kas?','receipt'=>'Bukti Nota Pengeluaran'] as $modal=>$text) {
            $this->get(route('bendahara.pengeluaran.show',['expense'=>$expense,'modal'=>$modal]))->assertOk()->assertSee($text);
        }
        Storage::disk('local')->delete($expense->receipt_path);
        $this->put(route('bendahara.pengeluaran.update',$expense),$this->data())->assertSessionHasErrors('receipt');
        $this->assertDatabaseCount('audit_logs',0);
    }
}
