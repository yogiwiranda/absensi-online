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
<?php if (!$hasFace): ?>
    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm leading-relaxed text-amber-800">
        <p class="font-semibold">Template wajah belum terdaftar</p>
        <p class="mt-1 text-xs">Absensi membutuhkan verifikasi wajah. Hubungi admin untuk melakukan enrollment wajah terlebih dahulu.</p>
    </div>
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

<?php if ($action !== null && $hasFace): ?>
<form id="attendanceForm" method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="space-y-4">
    <section class="card space-y-3">
        <div class="flex items-center justify-between">
            <h3 class="card-title">Verifikasi Wajah</h3>
            <span id="faceState" class="badge badge-gray">Belum siap</span>
        </div>

        <div class="relative overflow-hidden rounded-2xl bg-slate-900" style="aspect-ratio: 4 / 3;">
            <video id="faceVideo" class="hidden h-full w-full object-cover" playsinline muted></video>
            <div id="facePlaceholder" class="absolute inset-0 grid place-items-center p-4 text-center text-xs text-slate-300">
                Menyiapkan kamera... Anda juga dapat mengunggah foto wajah.
            </div>
            <div class="pointer-events-none absolute inset-0 grid place-items-center">
                <div class="h-[62%] w-[46%] rounded-[50%] border-2 border-dashed border-teal-300/70"></div>
            </div>
        </div>

        <label class="btn btn-secondary btn-block cursor-pointer">
            <?= absIcon("user", "h-4 w-4") ?> Unggah Foto (opsional)
            <input id="photoInput" name="photo" type="file" accept="image/*" capture="user" class="hidden">
        </label>
        <p id="photoName" class="text-xs text-slate-500">Kamera disiapkan otomatis. Foto diambil saat Anda menekan <?= e($submitLabel) ?>.</p>
        <input type="hidden" name="descriptor" id="descriptorField" value="">
    </section>

    <section class="card space-y-3">
        <div class="flex items-center justify-between">
            <h3 class="card-title">Lokasi Anda</h3>
            <span id="geoState" class="badge badge-gray">Otomatis saat absen</span>
        </div>
        <p class="text-xs text-slate-500">Radius kantor: <?= e((string) $settings["radius_m"]) ?> m dari titik kantor. Lokasi diambil otomatis saat Anda menekan <?= e($submitLabel) ?>.</p>
        <p id="geoText" class="text-xs text-slate-500">Koordinat belum tersedia.</p>
        <input type="hidden" name="lat" id="latField" value="">
        <input type="hidden" name="lng" id="lngField" value="">
        <details class="rounded-xl bg-slate-50 p-3">
            <summary class="cursor-pointer text-xs font-semibold text-slate-600">Isi koordinat manual (opsional / dev)</summary>
            <div class="mt-2 grid grid-cols-2 gap-2">
                <div>
                    <label class="label" for="manualLat">Latitude</label>
                    <input class="input" id="manualLat" type="text" inputmode="decimal" placeholder="<?= e((string) $settings["office_lat"]) ?>">
                </div>
                <div>
                    <label class="label" for="manualLng">Longitude</label>
                    <input class="input" id="manualLng" type="text" inputmode="decimal" placeholder="<?= e((string) $settings["office_lng"]) ?>">
                </div>
            </div>
        </details>
    </section>

    <button type="submit" id="submitBtn" class="btn btn-primary btn-block"><?= absIcon("check", "h-4 w-4") ?> <?= e($submitLabel) ?></button>
    <p class="text-center text-xs text-slate-500">Satu ketukan: kamera mengambil foto dan lokasi diambil otomatis.</p>
</form>

<script>
document.addEventListener("DOMContentLoaded", function () {
    "use strict";

    var config = window.__PAGE__ || {};
    var form = document.getElementById("attendanceForm");
    var video = document.getElementById("faceVideo");
    var placeholder = document.getElementById("facePlaceholder");
    var photoInput = document.getElementById("photoInput");
    var photoName = document.getElementById("photoName");
    var descriptorField = document.getElementById("descriptorField");
    var faceState = document.getElementById("faceState");
    var geoState = document.getElementById("geoState");
    var geoText = document.getElementById("geoText");
    var latField = document.getElementById("latField");
    var lngField = document.getElementById("lngField");
    var manualLat = document.getElementById("manualLat");
    var manualLng = document.getElementById("manualLng");
    var submitBtn = document.getElementById("submitBtn");
    var originalSubmitHtml = submitBtn.innerHTML;
    var stream = null;
    var cameraPromise = null;
    var cameraError = null;
    var descriptorReady = false;
    var descriptorPromise = null;
    var uploadError = null;
    var processing = false;

    function setBadge(el, text, cls) {
        el.textContent = text;
        el.className = "badge " + cls;
    }

    function delay(ms) {
        return new Promise(function (resolve) { window.setTimeout(resolve, ms); });
    }

    function haversine(lat1, lng1, lat2, lng2) {
        var R = 6371000;
        var toRad = function (d) { return (d * Math.PI) / 180; };
        var dLat = toRad(lat2 - lat1);
        var dLng = toRad(lng2 - lng1);
        var a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
            Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
        return R * 2 * Math.asin(Math.min(1, Math.sqrt(a)));
    }

    function updateGeoDisplay(lat, lng) {
        latField.value = lat;
        lngField.value = lng;
        var distance = haversine(parseFloat(lat), parseFloat(lng), config.office_lat, config.office_lng);
        geoText.textContent = "Koordinat: " + parseFloat(lat).toFixed(6) + ", " + parseFloat(lng).toFixed(6) +
            " - jarak " + Math.round(distance) + " m dari kantor";
        if (distance <= config.radius_m) {
            setBadge(geoState, "Dalam radius", "badge-green");
        } else {
            setBadge(geoState, "Di luar radius", "badge-red");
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
                resolve(ok);
            }
            function onReady() {
                if (video.videoWidth > 0 && video.readyState >= 2) finish(true);
            }
            video.addEventListener("loadeddata", onReady);
            video.addEventListener("canplay", onReady);
            window.setTimeout(function () {
                finish(video.videoWidth > 0 && video.readyState >= 2);
            }, timeoutMs);
        });
    }

    function computeDescriptorFromFile(file) {
        return window.FaceEngine.descriptorFromFile(file).then(function (values) {
            descriptorField.value = JSON.stringify(values);
            descriptorReady = true;
            uploadError = null;
            setBadge(faceState, "Wajah siap", "badge-green");
            return values;
        });
    }

    function startCamera() {
        if (!window.FaceEngine) {
            cameraError = new Error("Library verifikasi wajah belum termuat.");
            setBadge(faceState, "Library belum siap", "badge-red");
            placeholder.textContent = "Gunakan tombol Unggah Foto untuk memilih foto wajah.";
            return;
        }
        placeholder.textContent = "Menyiapkan kamera...";
        setBadge(faceState, "Menyiapkan kamera", "badge-blue");
        cameraPromise = window.FaceEngine.requestCamera(video).then(function (mediaStream) {
            stream = mediaStream;
            cameraError = null;
            video.classList.remove("hidden");
            placeholder.classList.add("hidden");
            setBadge(faceState, "Kamera aktif", "badge-green");
            if (!descriptorReady) {
                photoName.textContent = "Kamera aktif. Foto & lokasi diambil otomatis saat Anda menekan tombol.";
            }
            return mediaStream;
        }).catch(function (err) {
            cameraError = err;
            stream = null;
            video.classList.add("hidden");
            placeholder.classList.remove("hidden");
            placeholder.textContent = "Kamera tidak dapat diakses. Gunakan tombol Unggah Foto untuk memilih foto wajah.";
            setBadge(faceState, "Kamera gagal", "badge-red");
            photoName.textContent = err.message;
            return null;
        });
    }

    photoInput.addEventListener("change", function () {
        var file = photoInput.files && photoInput.files[0];
        descriptorReady = false;
        descriptorField.value = "";
        uploadError = null;
        descriptorPromise = null;
        if (!file) {
            return;
        }
        setBadge(faceState, "Menghitung wajah", "badge-blue");
        photoName.textContent = "Foto dipilih: " + file.name + " - menghitung data wajah...";
        descriptorPromise = computeDescriptorFromFile(file).then(function () {
            if (descriptorReady) {
                photoName.textContent = "Foto siap: " + file.name + " (dipakai untuk absensi).";
            }
        }).catch(function (err) {
            descriptorReady = false;
            descriptorPromise = null;
            uploadError = err;
            setBadge(faceState, "Wajah gagal", "badge-red");
            photoName.textContent = err.message;
        });
    });

    [manualLat, manualLng].forEach(function (input) {
        input.addEventListener("input", function () {
            var a = manualLat.value.trim();
            var b = manualLng.value.trim();
            if (a !== "" && b !== "" && isFinite(parseFloat(a)) && isFinite(parseFloat(b))) {
                updateGeoDisplay(parseFloat(a), parseFloat(b));
            } else {
                latField.value = "";
                lngField.value = "";
            }
        });
    });

    function prepareDescriptor() {
        if (descriptorReady && descriptorField.value) {
            return Promise.resolve(true);
        }

        var waitUpload = descriptorPromise ? descriptorPromise.then(function () { return true; }) : Promise.resolve(false);
        return waitUpload.then(function () {
            if (descriptorReady && descriptorField.value) return true;
            if (uploadError) {
                throw new Error(uploadError.message + " Gunakan foto lain atau kamera.");
            }

            var selected = photoInput.files && photoInput.files[0];
            if (selected) {
                setBadge(faceState, "Menghitung wajah", "badge-blue");
                return computeDescriptorFromFile(selected).then(function () {
                    photoName.textContent = "Foto siap: " + selected.name + " (dipakai untuk absensi).";
                    return true;
                }).catch(function (err) {
                    throw new Error(err.message + " Gunakan foto lain atau kamera.");
                });
            }

            var waitCamera = cameraPromise && !stream && !cameraError ? Promise.race([cameraPromise, delay(4000)]) : Promise.resolve(null);
            return waitCamera.then(function () {
                if (!stream || !window.FaceEngine) {
                    if (cameraError) {
                        throw new Error(cameraError.message + " Gunakan tombol Unggah Foto.");
                    }
                    throw new Error("Kamera belum siap dan belum ada foto. Tunggu kamera aktif atau unggah foto wajah.");
                }
                setBadge(faceState, "Mengambil foto", "badge-blue");
                return waitForVideo(3000).then(function (ready) {
                    if (!ready) {
                        throw new Error("Kamera belum menampilkan gambar. Tunggu sebentar lalu coba lagi.");
                    }
                    return window.FaceEngine.captureFrameToFile(video, "absensi.jpg");
                }).then(function (file) {
                    window.FaceEngine.setFileInput(photoInput, file, true);
                    photoName.textContent = "Foto diambil dari kamera - menghitung data wajah...";
                    return computeDescriptorFromFile(file).then(function () {
                        photoName.textContent = "Foto diambil dari kamera dan siap dikirim.";
                        return true;
                    });
                });
            });
        });
    }

    function geoErrorMessage(err) {
        if (err && err.code === 1) {
            return "Izin lokasi ditolak. Aktifkan izin lokasi di browser atau isi koordinat manual (opsi dev).";
        }
        if (err && err.code === 2) {
            return "Lokasi tidak tersedia. Pastikan GPS aktif atau isi koordinat manual (opsi dev).";
        }
        if (err && err.code === 3) {
            return "Waktu mengambil lokasi habis. Coba lagi atau isi koordinat manual (opsi dev).";
        }
        return "Gagal mengambil lokasi. Pastikan izin lokasi aktif dan akses HTTPS/localhost.";
    }

    function acquireLocation() {
        var manualA = manualLat.value.trim();
        var manualB = manualLng.value.trim();
        if (manualA !== "" && manualB !== "") {
            var parsedLat = parseFloat(manualA);
            var parsedLng = parseFloat(manualB);
            if (!isFinite(parsedLat) || !isFinite(parsedLng)) {
                return Promise.reject(new Error("Koordinat manual tidak valid."));
            }
            updateGeoDisplay(parsedLat, parsedLng);
            return Promise.resolve();
        }

        if (!navigator.geolocation) {
            setBadge(geoState, "GPS tidak tersedia", "badge-red");
            geoText.textContent = "Browser tidak mendukung geolocation. Isi koordinat manual (opsi dev).";
            return Promise.reject(new Error("Browser tidak mendukung geolocation. Isi koordinat manual (opsi dev)."));
        }

        setBadge(geoState, "Mengambil lokasi", "badge-blue");
        geoText.textContent = "Meminta izin dan mengambil lokasi...";
        return new Promise(function (resolve, reject) {
            navigator.geolocation.getCurrentPosition(function (pos) {
                updateGeoDisplay(pos.coords.latitude, pos.coords.longitude);
                resolve();
            }, function (err) {
                var message = geoErrorMessage(err);
                setBadge(geoState, "GPS gagal", "badge-red");
                geoText.textContent = message;
                reject(new Error(message));
            }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
        });
    }

    form.addEventListener("submit", function (event) {
        event.preventDefault();
        event.stopImmediatePropagation();
        if (processing) return;

        processing = true;
        submitBtn.disabled = true;
        submitBtn.textContent = "Memproses...";

        (async function () {
            try {
                if (!window.FaceEngine) {
                    throw new Error("Library verifikasi wajah belum termuat.");
                }
                setBadge(faceState, "Menyiapkan wajah", "badge-blue");
                var ok = await prepareDescriptor();
                if (!ok) {
                    throw new Error("Wajah belum siap. Tunggu kamera aktif atau unggah foto wajah.");
                }
                await acquireLocation();
                if (stream) window.FaceEngine.stopCamera(stream);
                submitBtn.textContent = "Mengirim...";
                form.submit();
            } catch (err) {
                processing = false;
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalSubmitHtml;
                window.absToast(err.message || "Absensi gagal diproses.", "danger");
            }
        })();
    });

    window.addEventListener("pagehide", function () {
        if (stream && window.FaceEngine) window.FaceEngine.stopCamera(stream);
    });

    startCamera();
});
</script>
<?php elseif ($action === null): ?>
<div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
    Absensi hari ini sudah lengkap. Terima kasih!
</div>
<a class="btn btn-secondary btn-block" href="/attendances">Lihat Riwayat Absensi</a>
<?php endif; ?>
