<?php

declare(strict_types=1);
?>
    <p class="mt-8 text-center text-xs text-slate-400"><?= e(APP_NAME) ?> &middot; v<?= e(APP_VERSION) ?></p>
</div>
<script src="/js/app.js?v=<?= (int) @filemtime(__DIR__ . "/../../public/js/app.js") ?>"></script>
</body>
</html>
