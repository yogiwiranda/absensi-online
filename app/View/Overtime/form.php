<section class="card">
    <h3 class="card-title">Form Pengajuan Lembur</h3>
    <p class="card-sub">Untuk <?= e($employee->name) ?></p>
    <form method="post" action="/overtimes" class="mt-3 space-y-3">
        <div>
            <label class="label" for="overtime_date">Tanggal Lembur</label>
            <input class="input" id="overtime_date" name="overtime_date" type="date" value="<?= e(date("Y-m-d")) ?>" required>
        </div>
        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="label" for="start_time">Jam Mulai</label>
                <input class="input" id="start_time" name="start_time" type="time" value="17:00" required>
            </div>
            <div>
                <label class="label" for="end_time">Jam Selesai</label>
                <input class="input" id="end_time" name="end_time" type="time" value="19:00" required>
            </div>
        </div>
        <p class="text-xs text-slate-500">Jam selesai harus lebih besar dari jam mulai. Durasi dihitung otomatis oleh server.</p>
        <div>
            <label class="label" for="description">Uraian Pekerjaan</label>
            <textarea class="input" id="description" name="description" rows="3" placeholder="Jelaskan pekerjaan lembur…" required></textarea>
        </div>
        <button type="submit" class="btn btn-primary btn-block"><?= absIcon("send", "h-4 w-4") ?> Kirim Pengajuan</button>
    </form>
</section>
<p class="rounded-xl bg-slate-100 px-3 py-2 text-xs leading-relaxed text-slate-600">Lembur yang disetujui admin dihitung pada slip gaji periode terkait sesuai tarif lembur per jam di pengaturan.</p>
<a class="btn btn-secondary btn-block" href="/overtimes">Kembali</a>
