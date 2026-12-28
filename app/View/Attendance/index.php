<?php

declare(strict_types=1);

$action = $today === null ? "/attendance/clock-in" : ($today->clockOutAt === null ? "/attendance/clock-out" : null);
$submitLabel = $today === null ? "Clock In" : "Clock Out";
$pageConfig = [
    "office_lat" => $settings["office_lat"],
    "office_lng" => $settings["office_lng"],
    "radius_m" => $settings["radius_m"],
];
?>
<?php if ($action !== null): ?>
<form id="attendanceForm" method="post" action="<?= e($action) ?>" class="space-y-4">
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
        <p class="flex items-center gap-1.5 text-xs text-slate-500"><?= absIcon("map", "h-3.5 w-3.5") ?> Lokasi GPS otomatis · Radius kantor <?= e((string) $settings["radius_m"]) ?> m</p>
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

    startCamera();
});
</script>
<?php endif; ?>

<section class="card">
    <div class="flex items-center justify-between">
        <div>
            <h3 class="card-title"><?= e(formatDate($todayDate)) ?></h3>
            <p class="card-sub">Jam kerja mulai <?= e($settings["work_start"]) ?> (toleransi <?= e((string) $settings["late_tolerance"]) ?> menit)</p>
        </div>
        <?php if ($today !== null): ?>
            <?= statusBadge($today->status) ?>
        <?php else: ?>
            <span class="badge badge-gray">Belum Absen</span>
        <?php endif; ?>
    </div>
    <dl class="mt-3 divide-y divide-slate-100">
        <div class="kv"><dt>Clock In</dt><dd><?= e(formatTime($today?->clockInAt)) ?> <?= $today?->clockInDistanceM !== null ? "· " . e((string) $today->clockInDistanceM) . " m" : "" ?></dd></div>
        <div class="kv"><dt>Clock Out</dt><dd><?= e(formatTime($today?->clockOutAt)) ?> <?= $today?->clockOutDistanceM !== null ? "· " . e((string) $today->clockOutDistanceM) . " m" : "" ?></dd></div>
    </dl>
</section>

<?php if ($action === null): ?>
<div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
    Absensi hari ini sudah lengkap. Terima kasih!
</div>
<a class="btn btn-secondary btn-block" href="/attendances">Lihat Riwayat Absensi</a>
<?php endif; ?>
