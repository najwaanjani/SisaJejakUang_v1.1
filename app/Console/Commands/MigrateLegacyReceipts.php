<?php

namespace App\Console\Commands;

use App\Models\Transaksi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class MigrateLegacyReceipts extends Command
{
    protected $signature = 'sju:migrate-receipts';

    protected $description = 'Memindahkan file struk legacy dari public/uploads/receipts ke storage privat';

    public function handle(): int
    {
        $moved = 0;
        $publicRoot = realpath(public_path('uploads/receipts'));
        if ($publicRoot === false || !is_dir($publicRoot)) {
            $this->info('Tidak ada direktori public/uploads/receipts yang perlu dimigrasikan.');
            return self::SUCCESS;
        }

        $transactions = Transaksi::whereNotNull('bukti_pengeluaran')
            ->where('bukti_pengeluaran', 'like', 'uploads/receipts/%')
            ->get();

        foreach ($transactions as $trx) {
            $oldPath = ltrim((string) $trx->bukti_pengeluaran, '/');
            $fullOld = realpath(public_path($oldPath));
            if ($fullOld === false || !str_starts_with($fullOld, $publicRoot) || !is_file($fullOld)) {
                continue;
            }

            $month = substr((string) $trx->tanggal_transaksi, 0, 7) ?: date('Y-m');
            $newRel = "private/receipts/{$trx->user_id}/{$month}/" . basename($oldPath);

            Storage::disk('local')->put($newRel, (string) file_get_contents($fullOld));
            $trx->bukti_pengeluaran = $newRel;
            $trx->save();

            @unlink($fullOld);
            $moved++;
        }

        $this->info("Migrasi struk privat selesai: {$moved} file dipindahkan.");
        return self::SUCCESS;
    }
}
