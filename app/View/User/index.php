<?php

declare(strict_types=1);

use Programmerkeren\AbsensiOnline\Domain\User;

?>
<a class="btn btn-primary btn-block" href="/users/create"><?= absIcon("plus", "h-4 w-4") ?> Tambah Pengguna</a>

<?php if ($users === []): ?>
    <div class="empty">Belum ada pengguna.</div>
<?php else: ?>
    <div class="space-y-2">
        <?php foreach ($users as $account): ?>
            <?php
            $isSelf = $account->id === $user->id;
            $isProtected = $isSelf || ($account->isSuperadmin() && !$user->isSuperadmin());
            $roleOptions = $user->isSuperadmin() ? ["superadmin", "admin", "user"] : ["admin", "user"];
            ?>
            <article class="card">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold text-slate-900"><?= e($account->name) ?><?= $isSelf ? " (Anda)" : "" ?></p>
                        <p class="truncate text-xs text-slate-500"><?= e($account->email) ?></p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1">
                        <span class="badge badge-blue"><?= e($account->role) ?></span>
                        <span class="badge <?= $account->isActive ? "badge-green" : "badge-gray" ?>"><?= $account->isActive ? "Aktif" : "Nonaktif" ?></span>
                    </div>
                </div>

                <?php if (!$isProtected): ?>
                    <form method="post" action="/users/<?= (int) $account->id ?>/role" class="mt-3 flex gap-2">
                        <select class="input" name="role" aria-label="Role pengguna">
                            <?php foreach ($roleOptions as $role): ?>
                                <option value="<?= e($role) ?>"<?= $account->role === $role ? " selected" : "" ?>><?= e($role) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-secondary btn-sm">Simpan Role</button>
                    </form>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <form method="post" action="/users/<?= (int) $account->id ?>/toggle" class="inline">
                            <button type="submit" class="btn btn-secondary btn-sm"><?= $account->isActive ? "Nonaktifkan" : "Aktifkan" ?></button>
                        </form>
                        <form method="post" action="/users/<?= (int) $account->id ?>/delete" class="inline">
                            <button type="submit" class="btn btn-danger btn-sm" data-confirm="Hapus pengguna <?= e($account->name) ?>?"><?= absIcon("trash", "h-3.5 w-3.5") ?> Hapus</button>
                        </form>
                    </div>
                <?php else: ?>
                    <p class="mt-2 text-[11px] text-slate-400">Akun ini dilindungi (akun Anda sendiri atau superadmin).</p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
