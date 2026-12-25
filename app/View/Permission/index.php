<?php

declare(strict_types=1);

$s = $settings;
?>
<div class="flex gap-1.5">
    <?php foreach ($roles as $role): ?>
        <a class="tab<?= $activeRole === $role ? " is-active" : "" ?>" href="/permissions?role=<?= e($role) ?>"><?= e($role) ?></a>
    <?php endforeach; ?>
</div>

<section class="card">
    <h3 class="card-title mb-1">Hak Akses Role: <?= e($activeRole) ?></h3>
    <?php if ($activeRole === "superadmin"): ?>
        <p class="mt-2 rounded-xl bg-teal-50 px-3 py-2 text-xs leading-relaxed text-teal-800">Role <strong>superadmin</strong> selalu memiliki seluruh hak akses dan tidak dapat diubah.</p>
    <?php else: ?>
        <form method="post" action="/permissions/roles" class="mt-2 space-y-3">
            <input type="hidden" name="role" value="<?= e($activeRole) ?>">
            <?php foreach ($permissions as $module => $keys): ?>
                <fieldset>
                    <legend class="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500"><?= e($module) ?></legend>
                    <div class="space-y-1">
                        <?php foreach ($keys as $key => $label): ?>
                            <label class="flex items-center gap-2 rounded-xl border border-slate-100 px-3 py-2 text-sm text-slate-700">
                                <input type="checkbox" name="permissions[]" value="<?= e($key) ?>" class="h-4 w-4 accent-teal-600"<?= in_array($key, $roleKeys, true) ? " checked" : "" ?>>
                                <span class="flex-1"><?= e($label) ?></span>
                                <code class="text-[10px] text-slate-400"><?= e($key) ?></code>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            <?php endforeach; ?>
            <button type="submit" class="btn btn-primary btn-block"><?= absIcon("check", "h-4 w-4") ?> Simpan Hak Akses</button>
        </form>
    <?php endif; ?>
</section>

<section class="card">
    <h3 class="card-title mb-3">Pengaturan Aplikasi &amp; Absensi</h3>
    <form method="post" action="/permissions/settings" class="space-y-3">
        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="label" for="office_latitude">Latitude Kantor</label>
                <input class="input" id="office_latitude" name="office_latitude" type="text" inputmode="decimal" value="<?= e($s["office_latitude"] ?? "") ?>" required>
            </div>
            <div>
                <label class="label" for="office_longitude">Longitude Kantor</label>
                <input class="input" id="office_longitude" name="office_longitude" type="text" inputmode="decimal" value="<?= e($s["office_longitude"] ?? "") ?>" required>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="label" for="attendance_radius_m">Radius Absensi (m)</label>
                <input class="input" id="attendance_radius_m" name="attendance_radius_m" type="number" inputmode="numeric" min="1" step="1" value="<?= e($s["attendance_radius_m"] ?? "100") ?>" required>
            </div>
            <div>
                <label class="label" for="work_start_time">Jam Masuk</label>
                <input class="input" id="work_start_time" name="work_start_time" type="time" value="<?= e($s["work_start_time"] ?? "08:00") ?>" required>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-2">
            <div>
                <label class="label" for="late_tolerance_min">Toleransi Terlambat (menit)</label>
                <input class="input" id="late_tolerance_min" name="late_tolerance_min" type="number" inputmode="numeric" min="0" step="1" value="<?= e($s["late_tolerance_min"] ?? "15") ?>" required>
            </div>
            <div>
                <label class="label" for="face_match_threshold">Threshold Wajah</label>
                <input class="input" id="face_match_threshold" name="face_match_threshold" type="text" inputmode="decimal" value="<?= e($s["face_match_threshold"] ?? "0.6") ?>" required>
            </div>
        </div>
        <div>
            <label class="label" for="overtime_rate_per_hour">Tarif Lembur per Jam (Rp)</label>
            <input class="input" id="overtime_rate_per_hour" name="overtime_rate_per_hour" type="number" inputmode="decimal" min="0" step="0.01" value="<?= e($s["overtime_rate_per_hour"] ?? "0") ?>" required>
            <p class="mt-1 text-xs text-slate-500">Nilai 0 berarti lembur belum dihitung sebagai upah tambahan. Threshold wajah: jarak Euclidean maksimal descriptor (semakin kecil semakin ketat).</p>
        </div>
        <label class="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="allow_registration" value="1" class="h-4 w-4 accent-teal-600"<?= ($s["allow_registration"] ?? "0") === "1" ? " checked" : "" ?>> Izinkan registrasi publik (akun baru tetap perlu aktivasi admin)
        </label>
        <button type="submit" class="btn btn-primary btn-block"><?= absIcon("check", "h-4 w-4") ?> Simpan Pengaturan</button>
    </form>
</section>
