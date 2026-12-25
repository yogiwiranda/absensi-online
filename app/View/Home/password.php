<section class="card">
    <h3 class="card-title mb-3">Ubah Password</h3>
    <form method="post" action="/password" class="space-y-3">
        <div>
            <label class="label" for="old_password">Password Lama</label>
            <div class="relative">
                <input class="input pr-12" id="old_password" name="old_password" type="password" autocomplete="current-password" required>
                <button type="button" class="icon-btn absolute right-1 top-1/2 h-9 w-9 -translate-y-1/2" data-pw-toggle="#old_password" aria-label="Tampilkan password"><?= absIcon("eye", "h-4 w-4") ?></button>
            </div>
        </div>
        <div>
            <label class="label" for="new_password">Password Baru</label>
            <div class="relative">
                <input class="input pr-12" id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="6" placeholder="Minimal 6 karakter" required>
                <button type="button" class="icon-btn absolute right-1 top-1/2 h-9 w-9 -translate-y-1/2" data-pw-toggle="#new_password" aria-label="Tampilkan password"><?= absIcon("eye", "h-4 w-4") ?></button>
            </div>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Simpan Password</button>
    </form>
</section>
<a class="btn btn-secondary btn-block" href="/profile">Kembali ke Profil</a>
