<?php

declare(strict_types=1);
?>
<section class="card">
    <h3 class="card-title">Form Revisi Absensi</h3>
    <p class="card-sub">Untuk <?= e($employee->name) ?><?= $employee->nip ? " · " . e($employee->nip) : "" ?></p>

    <div class="mt-3 rounded-xl bg-slate-50 px-3 py-2.5 text-xs leading-relaxed text-slate-600">
        <p class="font-semibold text-slate-700">Absensi <?= e(formatDate($selectedDate)) ?></p>
        <?php if ($attendance !== null): ?>
            <div class="mt-1 flex flex-wrap items-center gap-1.5"><?= statusBadge($attendance->status) ?><?= shiftBadge($attendance->shift) ?></div>
            <p class="mt-1">Clock In: <?= e(formatTime($attendance->clockInAt)) ?> · Clock Out: <?= e(formatTime($attendance->clockOutAt)) ?></p>
        <?php else: ?>
            <p class="mt-1 text-slate-500">Belum ada data absensi pada tanggal ini.</p>
        <?php endif; ?>
    </div>

    <form method="post" action="/attendance-revisions" class="mt-3 space-y-3">
        <div>
            <label class="label" for="shift">Shift Kerja</label>
            <select class="input" id="shift" name="shift" required>
                <?php foreach ($shiftOptions as $key => $opt): ?>
                    <option value="<?= e($key) ?>"<?= $shift === $key ? " selected" : "" ?>><?= e($opt["label"]) ?> (<?= $opt["is_wfa"] ? "bebas" : e($opt["start"]) . "–" . e($opt["end"]) ?>)</option>
                <?php endforeach; ?>
            </select>
            <p class="mt-1 text-xs text-slate-500">Tanggal absensi dihitung otomatis dari jam masuk dan shift (Shift 3 yang masuk sebelum 12:00 WIB dihitung tanggal mulai shift kemarin).</p>
        </div>
        <div>
            <label class="label" for="clock_in_at">Jam Masuk (Clock In)</label>
            <input class="input" id="clock_in_at" name="clock_in_at" type="datetime-local" value="<?= e($prefill["clock_in_at"]) ?>" required>
        </div>
        <div>
            <label class="label" for="clock_out_at">Jam Pulang (Clock Out)</label>
            <input class="input" id="clock_out_at" name="clock_out_at" type="datetime-local" value="<?= e($prefill["clock_out_at"]) ?>" required>
        </div>
        <div>
            <label class="label" for="reason">Alasan Revisi</label>
            <textarea class="input" id="reason" name="reason" rows="3" maxlength="500" placeholder="Jelaskan alasan revisi (mis. lupa clock out, salah catat waktu)…" required></textarea>
        </div>
        <button type="submit" class="btn btn-primary btn-block"><?= absIcon("send", "h-4 w-4") ?> Kirim Pengajuan</button>
    </form>
</section>
<p class="rounded-xl bg-slate-100 px-3 py-2 text-xs leading-relaxed text-slate-600">Kedua jam wajib diisi. Jam pulang harus setelah jam masuk, durasi maksimal 24 jam, dan tidak boleh di masa depan. Revisi tidak dapat diajukan untuk tanggal yang sudah masuk periode penggajian final atau absensi berstatus cuti/izin/sakit.</p>
<a class="btn btn-secondary btn-block" href="/attendance-revisions">Kembali</a>
