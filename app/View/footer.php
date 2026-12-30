<?php

declare(strict_types=1);

$navItems = [
    ["href" => "/", "icon" => "home", "label" => "Beranda", "exact" => true],
    ["href" => "/attendance", "icon" => "camera", "label" => "Absensi", "match" => ["/attendance", "/attendances"]],
    ["href" => "/leaves", "icon" => "calendar", "label" => "Pengajuan", "match" => ["/leaves", "/overtimes", "/attendance-revisions"]],
    ["href" => "/payslips", "icon" => "receipt", "label" => "Slip", "match" => ["/payslips", "/payroll"]],
    ["href" => "/profile", "icon" => "user", "label" => "Profil", "match" => ["/profile", "/password"]],
];
?>
    </main>

    <nav class="bottom-nav" aria-label="Navigasi utama">
        <?php foreach ($navItems as $item): ?>
            <?php
            $active = false;
            if (!empty($item["exact"])) {
                $active = $activePath === $item["href"];
            } else {
                foreach ($item["match"] as $prefix) {
                    if (absNavActive($prefix, $activePath)) {
                        $active = true;
                        break;
                    }
                }
            }
            ?>
            <a class="bottom-nav-item<?= $active ? " is-active" : "" ?>" href="<?= e($item["href"]) ?>">
                <?= absIcon($item["icon"], "h-5 w-5") ?>
                <span><?= e($item["label"]) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
</div>
<script>
window.__PAGE__ = <?= isset($pageConfig) && is_array($pageConfig) ? json_encode($pageConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : "null" ?>;
</script>
<script src="/js/app.js?v=<?= (int) @filemtime(__DIR__ . "/../../public/js/app.js") ?>"></script>
</body>
</html>
