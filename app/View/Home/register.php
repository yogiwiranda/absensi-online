<form method="post" action="/register" class="space-y-4">
    <div>
        <label class="label" for="name">Nama Lengkap</label>
        <input class="input" id="name" name="name" type="text" autocomplete="name" placeholder="Nama Anda" required>
    </div>
    <div>
        <label class="label" for="email">Email</label>
        <input class="input" id="email" name="email" type="email" inputmode="email" autocomplete="email" placeholder="nama@email.com" required>
    </div>
    <div>
        <label class="label" for="password">Password</label>
        <div class="relative">
            <input class="input pr-12" id="password" name="password" type="password" autocomplete="new-password" placeholder="Minimal 6 karakter" minlength="6" required>
            <button type="button" class="icon-btn absolute right-1 top-1/2 h-9 w-9 -translate-y-1/2" data-pw-toggle="#password" aria-label="Tampilkan password"><?= absIcon("eye", "h-4 w-4") ?></button>
        </div>
    </div>
    <p class="rounded-xl bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-700">Akun baru berstatus nonaktif sampai diaktifkan oleh admin. Setelah aktif, login dan hubungi admin untuk menautkan data karyawan Anda.</p>
    <button type="submit" class="btn btn-primary btn-block">Daftar</button>
</form>
<p class="mt-6 text-center text-sm text-slate-500">Sudah punya akun? <a class="font-semibold text-teal-600 hover:underline" href="/login">Masuk</a></p>
