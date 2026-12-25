<section class="card">
    <h3 class="card-title">Form Pengajuan</h3>
    <p class="card-sub">Untuk <?= e($employee->name) ?></p>
    <form method="post" action="/leaves" enctype="multipart/form-data" class="mt-3 space-y-3">
        <div>
            <label class="label" for="type">Jenis Pengajuan</label>
            <select class="input" id="type" name="type" required>
                <option value="cuti">Cuti</option>
                <option value="izin">Izin</option>
                <option value="sakit">Sakit</option>
            </select>
        </div>
        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="label" for="start_date">Tanggal Mulai</label>
                <input class="input" id="start_date" name="start_date" type="date" value="<?= e(date("Y-m-d")) ?>" required>
            </div>
            <div>
                <label class="label" for="end_date">Tanggal Selesai</label>
                <input class="input" id="end_date" name="end_date" type="date" value="<?= e(date("Y-m-d")) ?>" required>
            </div>
        </div>
        <div>
            <label class="label" for="reason">Alasan</label>
            <textarea class="input" id="reason" name="reason" rows="3" placeholder="Jelaskan alasan pengajuan…" required></textarea>
        </div>
        <div>
            <label class="label" for="attachment">Lampiran (opsional)</label>
            <input class="input" id="attachment" name="attachment" type="file" accept="image/*,application/pdf">
            <p class="mt-1 text-xs text-slate-500">Foto surat dokter / bukti pendukung, maksimal 2 MB.</p>
        </div>
        <button type="submit" class="btn btn-primary btn-block"><?= absIcon("send", "h-4 w-4") ?> Kirim Pengajuan</button>
    </form>
</section>
<p class="rounded-xl bg-slate-100 px-3 py-2 text-xs leading-relaxed text-slate-600">Bila disetujui admin, tanggal-tanggal pengajuan akan ditandai pada absensi (hanya tanggal yang belum memiliki clock in).</p>
<a class="btn btn-secondary btn-block" href="/leaves">Kembali</a>
