<?php

declare(strict_types=1);
?>
<section class="card">
    <div class="flex items-center gap-3">
        <?php if ($employee->facePhoto !== null): ?>
            <img src="/uploads/<?= e($employee->facePhoto) ?>" alt="Foto wajah" class="h-16 w-16 rounded-2xl object-cover">
        <?php else: ?>
            <span class="grid h-16 w-16 place-items-center rounded-2xl bg-slate-100 text-slate-400"><?= absIcon("user", "h-8 w-8") ?></span>
        <?php endif; ?>
        <div class="min-w-0">
            <p class="truncate text-base font-bold text-slate-900"><?= e($employee->name) ?></p>
            <p class="text-xs text-slate-500"><?= e($employee->nip ?? "Tanpa NIP") ?></p>
            <span class="badge mt-1 <?= $hasFace ? "badge-green" : "badge-yellow" ?>"><?= $hasFace ? "Wajah Terdaftar" : "Belum Enrollment" ?></span>
        </div>
    </div>
</section>

<form id="faceForm" method="post" action="/employees/<?= (int) $employee->id ?>/face" enctype="multipart/form-data" class="space-y-4">
    <section class="card space-y-3">
        <div class="flex items-center justify-between">
            <h3 class="card-title">Ambil Template Wajah</h3>
            <span id="faceState" class="badge badge-gray">Belum siap</span>
        </div>
        <div class="relative overflow-hidden rounded-2xl bg-slate-900" style="aspect-ratio: 4 / 3;">
            <video id="faceVideo" class="hidden h-full w-full object-cover" playsinline muted></video>
            <div id="facePlaceholder" class="absolute inset-0 grid place-items-center p-4 text-center text-xs text-slate-300">
                Posisikan wajah di tengah bingkai dengan pencahayaan cukup, lalu aktifkan kamera.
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
        <p id="photoName" class="text-xs text-slate-500"><?= $hasFace ? "Enrollment ulang akan mengganti template wajah lama." : "Belum ada foto dipilih." ?></p>
        <input type="hidden" name="descriptor" id="descriptorField" value="">
    </section>
    <button type="submit" class="btn btn-primary btn-block"><?= absIcon("check", "h-4 w-4") ?> Simpan Template Wajah</button>
</form>

<?php if ($hasFace): ?>
<form method="post" action="/employees/<?= (int) $employee->id ?>/face/delete">
    <button type="submit" class="btn btn-danger btn-block" data-confirm="Hapus template wajah <?= e($employee->name) ?>? Karyawan tidak bisa absensi sampai enrollment ulang."><?= absIcon("trash", "h-4 w-4") ?> Hapus Template Wajah</button>
</form>
<?php endif; ?>

<a class="btn btn-secondary btn-block" href="/employees">Kembali ke Data Karyawan</a>

<script>
document.addEventListener("DOMContentLoaded", function () {
    var form = document.getElementById("faceForm");
    var video = document.getElementById("faceVideo");
    var placeholder = document.getElementById("facePlaceholder");
    var btnCamera = document.getElementById("btnCamera");
    var photoInput = document.getElementById("photoInput");
    var photoName = document.getElementById("photoName");
    var descriptorField = document.getElementById("descriptorField");
    var faceState = document.getElementById("faceState");
    var stream = null;
    var ready = false;
    var submitting = false;

    function setBadge(text, cls) {
        faceState.textContent = text;
        faceState.className = "badge " + cls;
    }

    function compute(file) {
        setBadge("Menghitung…", "badge-blue");
        return window.FaceEngine.descriptorFromFile(file).then(function (values) {
            descriptorField.value = JSON.stringify(values);
            ready = true;
            setBadge("Template siap", "badge-green");
            return values;
        });
    }

    btnCamera.addEventListener("click", function () {
        if (!window.FaceEngine) {
            setBadge("Library belum siap", "badge-red");
            return;
        }
        window.FaceEngine.requestCamera(video).then(function (mediaStream) {
            stream = mediaStream;
            video.classList.remove("hidden");
            placeholder.classList.add("hidden");
            setBadge("Kamera aktif", "badge-blue");
        }).catch(function (err) {
            setBadge("Kamera gagal", "badge-red");
            photoName.textContent = err.message;
        });
    });

    photoInput.addEventListener("change", function () {
        var file = photoInput.files && photoInput.files[0];
        if (!file) return;
        ready = false;
        photoName.textContent = "Menghitung template dari foto…";
        compute(file).then(function () {
            photoName.textContent = "Foto siap: " + file.name;
        }).catch(function (err) {
            setBadge("Gagal", "badge-red");
            photoName.textContent = err.message;
        });
    });

    form.addEventListener("submit", function (event) {
        if (submitting) return;
        event.preventDefault();
        event.stopImmediatePropagation();

        (async function () {
            try {
                if (!window.FaceEngine) {
                    window.absToast("Library wajah belum termuat.", "danger");
                    return;
                }
                if (!ready) {
                    if (video && !video.classList.contains("hidden") && video.videoWidth > 0) {
                        var file = await window.FaceEngine.captureFrameToFile(video, "enrollment.jpg");
                        window.FaceEngine.setFileInput(photoInput, file);
                        await compute(file);
                    } else if (photoInput.files && photoInput.files[0]) {
                        await compute(photoInput.files[0]);
                    } else {
                        window.absToast("Aktifkan kamera atau unggah foto wajah terlebih dahulu.", "warning");
                        return;
                    }
                }
                if (stream) window.FaceEngine.stopCamera(stream);
                submitting = true;
                form.submit();
            } catch (err) {
                setBadge("Gagal", "badge-red");
                window.absToast(err.message || "Gagal memproses wajah.", "danger");
            }
        })();
    });
});
</script>
