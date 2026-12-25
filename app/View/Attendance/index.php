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
                Aktifkan kamera lalu posisikan wajah di tengah bingkai. Alternatif: unggah foto wajah.
            </div>
            <div class="pointer-events-none absolute inset-0 grid place-items-center">
                <div class="h-[62%] w-[46%] rounded-[50%] border-2 border-dashed border-teal-300/70"></div>
            </div>
        </div>

        <div class="flex gap-2">
            <button type="button" id="btnCamera" class="btn btn-secondary flex-1"><?= absIcon("camera", "h-4 w-4") ?> Aktifkan Kamera</button>
            <label class="btn btn-secondary flex-1 cursor-pointer">
                <?= absIcon("user", "h-4 w-4") ?> Unggah Foto
                <input id="photoInput" name="photo" type="file" accept="image/*" capture="user" class="hidden">
            </label>
        </div>
        <p id="photoName" class="text-xs text-slate-500">Belum ada foto. Foto dipakai sebagai bukti &amp; sumber data wajah.</p>
        <input type="hidden" name="descriptor" id="descriptorField" value="">
    </section>

    <section class="card space-y-3">
        <div class="flex items-center justify-between">
            <h3 class="card-title">Lokasi Anda</h3>
            <span id="geoState" class="badge badge-gray">Belum diambil</span>
        </div>
        <p class="text-xs text-slate-500">Radius kantor: <?= e((string) $settings["radius_m"]) ?> m dari titik kantor. Aktifkan GPS untuk mengambil koordinat.</p>
        <button type="button" id="btnLocation" class="btn btn-secondary btn-block"><?= absIcon("map", "h-4 w-4") ?> Ambil Lokasi</button>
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
</form>

<script>
document.addEventListener("DOMContentLoaded", function () {
    var config = window.__PAGE__ || {};
    var form = document.getElementById("attendanceForm");
    var video = document.getElementById("faceVideo");
    var placeholder = document.getElementById("facePlaceholder");
    var btnCamera = document.getElementById("btnCamera");
    var photoInput = document.getElementById("photoInput");
    var photoName = document.getElementById("photoName");
    var descriptorField = document.getElementById("descriptorField");
    var faceState = document.getElementById("faceState");
    var btnLocation = document.getElementById("btnLocation");
    var geoState = document.getElementById("geoState");
    var geoText = document.getElementById("geoText");
    var latField = document.getElementById("latField");
    var lngField = document.getElementById("lngField");
    var manualLat = document.getElementById("manualLat");
    var manualLng = document.getElementById("manualLng");
    var stream = null;
    var descriptorReady = false;
    var submitting = false;

    function setBadge(el, text, cls) {
        el.textContent = text;
        el.className = "badge " + cls;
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
            " · jarak ± " + Math.round(distance) + " m dari kantor";
        if (distance <= config.radius_m) {
            setBadge(geoState, "Dalam radius", "badge-green");
        } else {
            setBadge(geoState, "Di luar radius", "badge-red");
        }
    }

    function computeDescriptorFromFile(file) {
        return window.FaceEngine.descriptorFromFile(file).then(function (values) {
            descriptorField.value = JSON.stringify(values);
            descriptorReady = true;
            setBadge(faceState, "Wajah siap", "badge-green");
            return values;
        });
    }

    btnCamera.addEventListener("click", function () {
        if (!window.FaceEngine) {
            setBadge(faceState, "Library belum siap", "badge-red");
            return;
        }
        window.FaceEngine.requestCamera(video).then(function (mediaStream) {
            stream = mediaStream;
            video.classList.remove("hidden");
            placeholder.classList.add("hidden");
            setBadge(faceState, "Kamera aktif", "badge-blue");
        }).catch(function (err) {
            setBadge(faceState, "Kamera gagal", "badge-red");
            photoName.textContent = err.message;
        });
    });

    photoInput.addEventListener("change", function () {
        var file = photoInput.files && photoInput.files[0];
        if (!file) return;
        descriptorReady = false;
        photoName.textContent = "Foto dipilih: " + file.name + " — menghitung data wajah…";
        computeDescriptorFromFile(file).then(function () {
            photoName.textContent = "Foto siap: " + file.name;
        }).catch(function (err) {
            setBadge(faceState, "Wajah gagal", "badge-red");
            photoName.textContent = err.message;
        });
    });

    btnLocation.addEventListener("click", function () {
        if (!navigator.geolocation) {
            setBadge(geoState, "GPS tidak tersedia", "badge-red");
            geoText.textContent = "Browser tidak mendukung geolocation. Isi koordinat manual.";
            return;
        }
        setBadge(geoState, "Mengambil…", "badge-blue");
        navigator.geolocation.getCurrentPosition(function (pos) {
            updateGeoDisplay(pos.coords.latitude, pos.coords.longitude);
        }, function (err) {
            setBadge(geoState, "GPS gagal", "badge-red");
            geoText.textContent = "Gagal mengambil lokasi (" + err.message + "). Pastikan izin lokasi aktif dan koneksi HTTPS/localhost.";
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    });

    [manualLat, manualLng].forEach(function (input) {
        input.addEventListener("input", function () {
            var a = manualLat.value.trim();
            var b = manualLng.value.trim();
            if (a !== "" && b !== "" && !isNaN(parseFloat(a)) && !isNaN(parseFloat(b))) {
                updateGeoDisplay(a, b);
            }
        });
    });

    async function prepareDescriptor() {
        if (descriptorReady && descriptorField.value) return true;

        if (video && !video.classList.contains("hidden") && video.videoWidth > 0) {
            var file = await window.FaceEngine.captureFrameToFile(video, "absensi.jpg");
            window.FaceEngine.setFileInput(photoInput, file);
            photoName.textContent = "Foto diambil dari kamera.";
            await computeDescriptorFromFile(file);
            return true;
        }

        var selected = photoInput.files && photoInput.files[0];
        if (selected) {
            await computeDescriptorFromFile(selected);
            return true;
        }

        return false;
    }

    form.addEventListener("submit", function (event) {
        if (submitting) return;
        event.preventDefault();
        event.stopImmediatePropagation();

        (async function () {
            try {
                if (!window.FaceEngine) {
                    window.absToast("Library verifikasi wajah belum termuat.", "danger");
                    return;
                }
                if (!latField.value || !lngField.value) {
                    window.absToast("Ambil lokasi terlebih dahulu (atau isi koordinat manual).", "warning");
                    return;
                }
                setBadge(faceState, "Memproses…", "badge-blue");
                var ok = await prepareDescriptor();
                if (!ok) {
                    setBadge(faceState, "Wajah belum siap", "badge-red");
                    window.absToast("Aktifkan kamera atau unggah foto wajah terlebih dahulu.", "warning");
                    return;
                }
                if (stream) window.FaceEngine.stopCamera(stream);
                submitting = true;
                var submitBtn = document.getElementById("submitBtn");
                submitBtn.disabled = true;
                submitBtn.textContent = "Memproses…";
                form.submit();
            } catch (err) {
                setBadge(faceState, "Wajah gagal", "badge-red");
                window.absToast(err.message || "Verifikasi wajah gagal.", "danger");
            }
        })();
    });
});
</script>
<?php elseif ($action === null): ?>
<div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
    Absensi hari ini sudah lengkap. Terima kasih!
</div>
<a class="btn btn-secondary btn-block" href="/attendances">Lihat Riwayat Absensi</a>
<?php endif; ?>
