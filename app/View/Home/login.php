<form method="post" action="/login" class="space-y-4">
    <div>
        <label class="label" for="email">Email</label>
        <input class="input" id="email" name="email" type="email" inputmode="email" autocomplete="username" placeholder="nama@email.com" required>
    </div>
    <div>
        <label class="label" for="password">Password</label>
        <div class="relative">
            <input class="input pr-12" id="password" name="password" type="password" autocomplete="current-password" placeholder="Masukkan password" required>
            <button type="button" class="icon-btn absolute right-1 top-1/2 h-9 w-9 -translate-y-1/2" data-pw-toggle="#password" aria-label="Tampilkan password"><?= absIcon("eye", "h-4 w-4") ?></button>
        </div>
    </div>
    <button type="submit" class="btn btn-primary btn-block">Masuk</button>
</form>
<?php if (!empty($allowRegistration)): ?>
    <p class="mt-6 text-center text-sm text-slate-500">Belum punya akun? <a class="font-semibold text-teal-600 hover:underline" href="/register">Daftar</a></p>
<?php endif; ?>
