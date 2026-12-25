<section class="card">
    <h3 class="card-title mb-3">Tambah Pengguna</h3>
    <form method="post" action="/users" class="space-y-3">
        <div>
            <label class="label" for="name">Nama</label>
            <input class="input" id="name" name="name" type="text" autocomplete="name" required>
        </div>
        <div>
            <label class="label" for="email">Email</label>
            <input class="input" id="email" name="email" type="email" inputmode="email" autocomplete="off" required>
        </div>
        <div>
            <label class="label" for="password">Password</label>
            <div class="relative">
                <input class="input pr-12" id="password" name="password" type="password" autocomplete="new-password" minlength="6" placeholder="Minimal 6 karakter" required>
                <button type="button" class="icon-btn absolute right-1 top-1/2 h-9 w-9 -translate-y-1/2" data-pw-toggle="#password" aria-label="Tampilkan password"><?= absIcon("eye", "h-4 w-4") ?></button>
            </div>
        </div>
        <div>
            <label class="label" for="role">Role</label>
            <select class="input" id="role" name="role">
                <?php foreach ($user->isSuperadmin() ? ["user", "admin", "superadmin"] : ["user", "admin"] as $role): ?>
                    <option value="<?= e($role) ?>"><?= e($role) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <label class="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="is_active" value="1" class="h-4 w-4 accent-teal-600" checked> Akun langsung aktif
        </label>
        <button type="submit" class="btn btn-primary btn-block"><?= absIcon("check", "h-4 w-4") ?> Simpan Pengguna</button>
    </form>
</section>
<a class="btn btn-secondary btn-block" href="/users">Kembali</a>
