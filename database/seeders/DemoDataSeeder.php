<?php

namespace Database\Seeders;

use App\Enums\ExpenseCategory;
use App\Enums\MemberStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Expense;
use App\Models\Member;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local') || ! config('kaskita.demo')) {
            throw new RuntimeException('Seeder demo hanya untuk APP_ENV=local dengan KASKITA_DEMO=true.');
        }

        $password = config('kaskita.demo_password');
        if (! is_string($password) || strlen($password) < 8) {
            throw new RuntimeException('Isi KASKITA_DEMO_PASSWORD di .env dengan minimal 8 karakter.');
        }

        if (User::exists() || Member::exists() || BillingPeriod::exists() || Expense::exists()) {
            throw new RuntimeException('Database tidak kosong. Seeder demo dibatalkan agar data tidak tertimpa.');
        }

        $files = [];

        try {
            DB::transaction(function () use ($password, &$files): void {
                $treasurer = User::create([
                    'name' => 'Ratna Sari (Demo)', 'email' => 'bendahara@kaskita.test',
                    'password' => $password, 'role' => Role::Bendahara,
                ]);

                $now = now();
                $prior = $now->copy()->startOfMonth()->subMonth();
                $current = $now->copy()->startOfMonth();
                $members = [];
                $names = ['Siti Rahmawati', 'Ahmad Fauzi', 'Hendra Wijaya', 'Dewi Lestari', 'Rizky Pratama', 'Nadia Putri'];
                for ($i = 1; $i <= 30; $i++) {
                    $user = User::create([
                        'name' => ($names[$i - 1] ?? sprintf('Anggota %02d', $i)).' (Demo)',
                        'email' => sprintf('anggota%02d@kaskita.test', $i),
                        'password' => $password, 'role' => Role::Anggota,
                    ]);
                    $members[] = Member::create([
                        'user_id' => $user->id, 'phone' => null,
                        'joined_at' => $prior->copy()->subMonth()->toDateString(), 'status' => MemberStatus::Aktif,
                    ]);
                }

                foreach ([[$prior, 28], [$current, 26]] as [$month, $paidCount]) {
                    $period = BillingPeriod::create([
                        'month' => $month->month, 'year' => $month->year,
                        'amount' => 150000, 'due_date' => $month->copy()->endOfMonth()->toDateString(),
                        'created_by' => $treasurer->id,
                    ]);
                    foreach ($members as $index => $member) {
                        $bill = Bill::create(['billing_period_id' => $period->id, 'member_id' => $member->id, 'amount' => 150000]);
                        if ($index < $paidCount) {
                            Payment::create([
                                'bill_id' => $bill->id, 'amount' => 150000, 'paid_at' => $month->toDateString(),
                                'method' => $index % 2 === 0 ? PaymentMethod::TransferBank : PaymentMethod::Tunai,
                                'reference_code' => sprintf('REF-%s-D%02d-01', $month->format('Ymd'), $index + 1),
                                'recorded_by' => $treasurer->id,
                            ]);
                        }
                    }
                }

                // Illustrative documents only, clearly identified as demo.
                $fixtures = [
                    ['Konsumsi Rapat Bulanan', ExpenseCategory::Konsumsi, 450000],
                    ['Alat Tulis & Cetak Dokumen', ExpenseCategory::Operasional, 225000],
                    ['Perlengkapan Kerja Bakti', ExpenseCategory::Kegiatan, 575000],
                ];
                foreach ($fixtures as $i => [$description, $category, $amount]) {
                    $name = 'nota-demo-'.($i + 1).'.png';
                    $path = 'receipts/demo/'.$name;
                    if (! Storage::disk('local')->put($path, file_get_contents(database_path('seeders/fixtures/'.$name)))) {
                        throw new RuntimeException('Gagal menulis bukti nota demo.');
                    }
                    $files[] = $path;

                    Expense::create([
                        'spent_at' => $now->toDateString(), 'category' => $category, 'description' => $description.' (Demo)',
                        'amount' => $amount, 'vendor_name' => 'Contoh Toko (Demo)',
                        'invoice_number' => 'DEMO-'.($i + 1), 'receipt_path' => $path,
                        'receipt_original_name' => $name, 'recorded_by' => $treasurer->id,
                    ]);
                }
            });
        } catch (Throwable $e) {
            foreach ($files as $path) { Storage::disk('local')->delete($path); }
            throw $e;
        }

        $this->command?->info('Data demo berhasil dibuat: 30 anggota, 60 tagihan, 54 pembayaran, 3 pengeluaran.');
    }
}
