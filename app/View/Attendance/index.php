<?php

declare(strict_types=1);

$isClockIn = $today === null;
$canClockOut = $today !== null && $today->clockInAt !== null && $today->clockOutAt === null;
$action = $isClockIn ? "/attendance/clock-in" : ($canClockOut ? "/attendance/clock-out" : null);
$submitLabel = $isClockIn ? "Clock In" : "Clock Out";
$activeShift = $today?->shift ?? "non_shift";
$activeSchedule = $today !== null ? ($shiftOptions[$activeShift] ?? $shiftOptions["non_shift"] ?? ["label" => \Programmerkeren\AbsensiOnline\Domain\Attendance::shiftLabel($activeShift), "start" => $settings["work_start"], "end" => $settings["work_end"], "is_wfa" => $activeShift === "wfa"]) : null;
$isActiveWfa = $today !== null && $activeShift === "wfa";
$pageConfig = [
    "office_lat" => $settings["office_lat"],
    "office_lng" => $settings["office_lng"],
    "radius_m" => $settings["radius_m"],
];
?>
<?php if ($action !== null): ?>
<form id="attendanceForm" method="post" action="<?= e($action) ?>" class="space-y-4">
    <section class="card space-y-2">
        <?php if ($isClockIn): ?>
            <label class="label" for="shiftSelect">Pilih Shift</label>
            <select class="input" id="shiftSelect" name="shift" required>
                <option value="">— Pilih shift terlebih dahulu —</option>
                <?php foreach ($shiftOptions as $key => $opt): ?>
                    <option value="<?= e($key) ?>"><?= e($opt["label"]) ?> (<?= e($opt["start"]) ?> - <?= $opt["is_wfa"] ? "bebas" : e($opt["end"]) ?>)</option>
                <?php endforeach; ?>
            </select>
            <p id="shiftHint" class="text-xs text-slate-500">Pilih shift terlebih dahulu sebelum clock in.</p>
        <?php else: ?>
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Shift Aktif</p>
            <div class="flex items-center justify-between gap-2">
                <p class="text-base font-extrabold text-slate-900"><?= e(\Programmerkeren\AbsensiOnline\Domain\Attendance::shiftLabel($activeShift)) ?></p>
                <?= shiftBadge($activeShift) ?>
            </div>
            <p class="text-xs text-slate-500">Jadwal <?= e($activeSchedule["start"] ?? $settings["work_start"]) ?> - <?= ($activeSchedule["is_wfa"] ?? false) ? "bebas" : e($activeSchedule["end"] ?? $settings["work_end"]) ?><?= $isActiveWfa ? " · WFA bebas radius kantor" : " · Radius kantor maks " . (int) $settings["radius_m"] . " m" ?></p>
        <?php endif; ?>
    </section>
    <section class="card space-y-3">
        <div class="flex items-center justify-between">
            <h3 class="card-title">Foto Absensi</h3>
            <span id="cameraState" class="badge badge-gray">Menyiapkan kamera</span>
        </div>

        <div class="relative overflow-hidden rounded-2xl bg-slate-900" style="aspect-ratio: 4 / 3;">
            <video id="cameraVideo" class="hidden h-full w-full object-cover" playsinline muted autoplay></video>
            <div id="cameraPlaceholder" class="absolute inset-0 grid place-items-center p-4 text-center text-xs text-slate-300">
                Menyiapkan kamera...
            </div>
            <div class="pointer-events-none absolute inset-0 grid place-items-center">
                <div class="h-[62%] w-[46%] rounded-[50%] border-2 border-dashed border-teal-300/70"></div>
            </div>
        </div>

        <div id="cameraErrorRow" class="hidden">
            <button type="button" id="retryCameraBtn" class="btn btn-secondary btn-block">Aktifkan Ulang Kamera</button>
        </div>

        <p id="cameraHint" class="text-xs text-slate-500">Posisikan wajah di dalam bingkai. Foto &amp; lokasi diambil otomatis saat Anda menekan <?= e($submitLabel) ?>.</p>
        <p class="flex items-center gap-1.5 text-xs text-slate-500"><?= absIcon("map", "h-3.5 w-3.5") ?> <span id="locationHint">Lokasi GPS otomatis · Radius kantor <?= e((string) $settings["radius_m"]) ?> m</span></p>
        <?php if (!$isClockIn && !$isActiveWfa): ?>
            <div>
                <label class="label" for="early_out_reason">Alasan Pulang Cepat (wajib bila clock-out sebelum jam <?= e($activeSchedule["end"] ?? $settings["work_end"]) ?>)</label>
                <input class="input" id="early_out_reason" name="early_out_reason" type="text" maxlength="180" placeholder="Contoh: izin keluarga mendesak">
                <p id="earlyOutHint" class="mt-1 text-xs text-slate-500">Clock-out sebelum jam pulang shift wajib menyertakan alasan.</p>
            </div>
        <?php endif; ?>
        <input type="hidden" name="photo_data" id="photoDataField" value="">
        <input type="hidden" name="lat" id="latField" value="">
        <input type="hidden" name="lng" id="lngField" value="">
        <button type="submit" id="submitBtn" class="btn btn-primary btn-block"><?= absIcon("check", "h-4 w-4") ?> <?= e($submitLabel) ?></button>
        <p class="text-center text-xs text-slate-500">Satu ketukan: foto kamera &amp; lokasi GPS dikirim bersamaan.</p>
    </section>
</form>

<script>
document.addEventListener("DOMContentLoaded", function () {
    "use strict";

    var form = document.getElementById("attendanceForm");
    var video = document.getElementById("cameraVideo");
    var placeholder = document.getElementById("cameraPlaceholder");
    var cameraState = document.getElementById("cameraState");
    var cameraHint = document.getElementById("cameraHint");
    var cameraErrorRow = document.getElementById("cameraErrorRow");
    var retryCameraBtn = document.getElementById("retryCameraBtn");
    var submitBtn = document.getElementById("submitBtn");
    var photoDataField = document.getElementById("photoDataField");
    var latField = document.getElementById("latField");
    var lngField = document.getElementById("lngField");
    var shiftSelect = document.getElementById("shiftSelect");
    var shiftHint = document.getElementById("shiftHint");
    var locationHint = document.getElementById("locationHint");
    var earlyOutInput = document.getElementById("early_out_reason");
    var earlyOutHint = document.getElementById("earlyOutHint");
    var shiftOptions = <?= json_encode($shiftOptions, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    var settingsRadius = <?= (int) $settings["radius_m"] ?>;
    var lateTolerance = <?= (int) $settings["late_tolerance"] ?>;
    var activeShift = <?= json_encode($activeShift, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    var activeDate = <?= json_encode($today?->attendanceDate ?? $todayDate, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    var clockingOut = <?= $action === "/attendance/clock-out" ? "true" : "false" ?>;
    var originalSubmitHtml = submitBtn.innerHTML;
    var stream = null;
    var cameraPromise = null;
    var cameraError = null;
    var processing = false;

    function setBadge(text, cls) {
        cameraState.textContent = text;
        cameraState.className = "badge " + cls;
    }

    function delay(ms) {
        return new Promise(function (resolve) { window.setTimeout(resolve, ms); });
    }

    function shiftRange(opt) {
        return opt.start + " - " + (opt.is_wfa ? "bebas" : opt.end);
    }

    function updateShiftUI() {
        var key = shiftSelect ? shiftSelect.value : activeShift;
        var opt = shiftOptions[key] || null;
        if (!opt) {
            if (shiftHint) shiftHint.textContent = "Pilih shift terlebih dahulu sebelum clock in.";
            if (locationHint) locationHint.textContent = "Lokasi GPS otomatis · Radius kantor " + settingsRadius + " m";
            return;
        }
        if (locationHint) {
            locationHint.textContent = opt.is_wfa
                ? "Mode WFA: foto & GPS tetap diambil, tanpa batas radius kantor."
                : "Lokasi GPS otomatis · Radius kantor maksimal " + settingsRadius + " m.";
        }
        if (shiftHint) {
            shiftHint.textContent = opt.is_wfa
                ? "WFA (Work From Anywhere): jam masuk mengikuti Non Shift " + opt.start + " (toleransi " + lateTolerance + " menit), pulang bebas."
                : "Jam kerja " + shiftRange(opt) + " · Terlambat setelah " + opt.start + " + toleransi " + lateTolerance + " menit.";
        }
    }

    function parseLocalDateTime(dateStr, timeStr) {
        var parts = dateStr.split("-");
        var timeParts = timeStr.split(":");
        return new Date(
            parseInt(parts[0], 10),
            parseInt(parts[1], 10) - 1,
            parseInt(parts[2], 10),
            parseInt(timeParts[0], 10),
            parseInt(timeParts[1], 10),
            0
        );
    }

    function updateEarlyOutState() {
        if (!clockingOut || !earlyOutInput) return;
        var opt = shiftOptions[activeShift];
        if (!opt || opt.is_wfa) return;
        var start = parseLocalDateTime(activeDate, opt.start);
        var end = parseLocalDateTime(activeDate, opt.end);
        if (end <= start) {
            end.setDate(end.getDate() + 1);
        }
        var isEarly = new Date() < end;
        if (earlyOutHint) {
            earlyOutHint.textContent = isEarly
                ? "Saat ini sebelum jam pulang (" + opt.end + "). Alasan pulang cepat wajib diisi."
                : "Clock-out pada atau setelah jam pulang (" + opt.end + ") tidak memerlukan alasan.";
        }
        if (isEarly) {
            earlyOutInput.setAttribute("required", "required");
        } else {
            earlyOutInput.removeAttribute("required");
        }
    }

    function waitForVideo(timeoutMs) {
        return new Promise(function (resolve) {
            if (video.videoWidth > 0 && video.readyState >= 2) {
                resolve(true);
                return;
            }
            var settled = false;
            function finish(ok) {
                if (settled) return;
                settled = true;
                video.removeEventListener("loadeddata", onReady);
                video.removeEventListener("canplay", onReady);
                window.clearTimeout(timer);
                resolve(ok);
            }
            function onReady() {
                if (video.videoWidth > 0 && video.readyState >= 2) finish(true);
            }
            var timer = window.setTimeout(function () {
                finish(video.videoWidth > 0 && video.readyState >= 2);
            }, timeoutMs);
            video.addEventListener("loadeddata", onReady);
            video.addEventListener("canplay", onReady);
        });
    }

    function startCamera() {
        cameraError = null;
        cameraErrorRow.classList.add("hidden");
        placeholder.classList.remove("hidden");
        video.classList.add("hidden");
        if (!window.AbsCamera) {
            cameraError = new Error("Fitur kamera belum siap. Muat ulang halaman.");
            setBadge("Kamera gagal", "badge-red");
            placeholder.textContent = "Fitur kamera belum siap. Muat ulang halaman.";
            cameraHint.textContent = cameraError.message;
            cameraErrorRow.classList.remove("hidden");
            cameraPromise = Promise.resolve(null);
            return;
        }
        setBadge("Menyiapkan kamera", "badge-blue");
        placeholder.textContent = "Menyiapkan kamera...";
        cameraPromise = window.AbsCamera.request(video).then(function (mediaStream) {
            stream = mediaStream;
            cameraError = null;
            video.classList.remove("hidden");
            placeholder.classList.add("hidden");
            cameraErrorRow.classList.add("hidden");
            setBadge("Kamera aktif", "badge-green");
            cameraHint.textContent = "Posisikan wajah di dalam bingkai. Foto & lokasi diambil otomatis saat Anda menekan <?= e($submitLabel) ?>.";
            return mediaStream;
        }).catch(function (err) {
            cameraError = err;
            stream = null;
            video.classList.add("hidden");
            placeholder.classList.remove("hidden");
            placeholder.textContent = "Kamera tidak dapat diakses.";
            cameraErrorRow.classList.remove("hidden");
            setBadge("Kamera gagal", "badge-red");
            cameraHint.textContent = err.message;
            return null;
        });
    }

    function geoErrorMessage(err) {
        if (err && err.code === 1) {
            return "Izin lokasi ditolak. Aktifkan izin lokasi di browser lalu coba lagi.";
        }
        if (err && err.code === 2) {
            return "Lokasi tidak tersedia. Pastikan GPS aktif lalu coba lagi.";
        }
        if (err && err.code === 3) {
            return "Waktu mengambil lokasi habis. Coba lagi.";
        }
        return "Gagal mengambil lokasi. Pastikan izin lokasi aktif dan akses HTTPS/localhost.";
    }

    function acquireLocation() {
        if (!navigator.geolocation) {
            return Promise.reject(new Error("Browser tidak mendukung geolocation. Gunakan HTTPS/localhost dan browser terbaru."));
        }
        return new Promise(function (resolve, reject) {
            navigator.geolocation.getCurrentPosition(function (pos) {
                latField.value = pos.coords.latitude;
                lngField.value = pos.coords.longitude;
                resolve();
            }, function (err) {
                reject(new Error(geoErrorMessage(err)));
            }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
        });
    }

    function capturePhoto() {
        var waitCamera = cameraPromise && !stream && !cameraError ? Promise.race([cameraPromise, delay(6000)]) : Promise.resolve(null);
        return waitCamera.then(function () {
            if (!stream || !window.AbsCamera) {
                throw new Error(cameraError ? cameraError.message : "Kamera belum siap. Tunggu sebentar lalu coba lagi.");
            }
            return waitForVideo(3000);
        }).then(function (ready) {
            if (!ready) {
                throw new Error("Kamera belum menampilkan gambar. Tunggu sebentar lalu coba lagi.");
            }
            var dataUrl = window.AbsCamera.captureDataUrl(video, 0.85);
            photoDataField.value = dataUrl;
            return dataUrl;
        });
    }

    retryCameraBtn.addEventListener("click", function () {
        if (stream && window.AbsCamera) {
            window.AbsCamera.stop(stream);
            stream = null;
        }
        startCamera();
    });

    form.addEventListener("submit", function (event) {
        event.preventDefault();
        event.stopImmediatePropagation();
        if (processing) return;

        processing = true;
        submitBtn.disabled = true;
        submitBtn.textContent = "Menyiapkan...";
        cameraHint.textContent = "Mengambil foto dan lokasi...";

        Promise.all([capturePhoto(), acquireLocation()]).then(function () {
            if (stream && window.AbsCamera) {
                window.AbsCamera.stop(stream);
            }
            submitBtn.textContent = "Mengirim...";
            form.submit();
        }).catch(function (err) {
            processing = false;
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalSubmitHtml;
            cameraHint.textContent = err.message || "Absensi gagal diproses.";
            window.absToast(err.message || "Absensi gagal diproses.", "danger");
        });
    });

    window.addEventListener("pagehide", function () {
        if (stream && window.AbsCamera) window.AbsCamera.stop(stream);
    });

    if (shiftSelect) {
        shiftSelect.addEventListener("change", updateShiftUI);
    }
    updateShiftUI();
    updateEarlyOutState();
    window.setInterval(updateEarlyOutState, 30000);

    startCamera();
});
</script>
<?php endif; ?>

<section class="card">
    <div class="flex items-start justify-between gap-2">
        <div>
            <h3 class="card-title"><?= e(formatDate($today !== null ? $today->attendanceDate : $todayDate)) ?></h3>
            <p class="card-sub">
                <?php if ($today !== null): ?>
                    <?= e(\Programmerkeren\AbsensiOnline\Domain\Attendance::shiftLabel($today->shift)) ?> · <?= e($activeSchedule["start"] ?? $settings["work_start"]) ?> - <?= ($activeSchedule["is_wfa"] ?? false) ? "bebas" : e($activeSchedule["end"] ?? $settings["work_end"]) ?> (toleransi <?= e((string) $settings["late_tolerance"]) ?> menit)
                <?php else: ?>
                    Pilih shift untuk melihat jam kerja (toleransi <?= e((string) $settings["late_tolerance"]) ?> menit)
                <?php endif; ?>
            </p>
        </div>
        <?php if ($today !== null): ?>
            <div class="flex flex-col items-end gap-1">
                <?= statusBadge($today->status) ?>
                <?= shiftBadge($today->shift) ?>
            </div>
        <?php else: ?>
            <span class="badge badge-gray">Belum Absen</span>
        <?php endif; ?>
    </div>
    <dl class="mt-3 divide-y divide-slate-100">
        <div class="kv"><dt>Clock In</dt><dd><?= e(formatTime($today?->clockInAt)) ?> <?= $today?->clockInDistanceM !== null ? "· " . e((string) $today->clockInDistanceM) . " m" : "" ?></dd></div>
        <div class="kv"><dt>Clock Out</dt><dd><?= e(formatTime($today?->clockOutAt)) ?> <?= $today?->clockOutDistanceM !== null ? "· " . e((string) $today->clockOutDistanceM) . " m" : "" ?></dd></div>
        <?php if ($today?->notes !== null && $today->notes !== ""): ?>
            <div class="kv"><dt>Catatan</dt><dd class="font-normal"><?= e($today->notes) ?></dd></div>
        <?php endif; ?>
    </dl>
</section>

<?php if ($action === null): ?>
<div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
    <?php if ($today !== null && $today->clockInAt === null && in_array($today->status, ["cuti", "izin", "sakit", "alpha"], true)): ?>
        Status absensi hari ini: <?= e(\Programmerkeren\AbsensiOnline\Domain\Attendance::statusLabel($today->status)) ?>.
    <?php else: ?>
        Absensi hari ini sudah lengkap. Terima kasih!
    <?php endif; ?>
</div>
<a class="btn btn-secondary btn-block" href="/attendances">Lihat Riwayat Absensi</a>
<?php endif; ?>
