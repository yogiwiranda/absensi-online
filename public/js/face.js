(function () {
  "use strict";

  var GRID_COLS = 16;
  var GRID_ROWS = 8;
  var DIMENSION = GRID_COLS * GRID_ROWS;

  function descriptorFromDrawable(drawable, width, height) {
    var size = Math.min(width, height) || 1;
    var sx = Math.max(0, Math.floor((width - size) / 2));
    var sy = Math.max(0, Math.floor((height - size) / 2));

    var canvas = document.createElement("canvas");
    canvas.width = GRID_COLS;
    canvas.height = GRID_ROWS;
    var ctx = canvas.getContext("2d", { willReadFrequently: true });
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = "high";
    ctx.drawImage(drawable, sx, sy, size, size, 0, 0, GRID_COLS, GRID_ROWS);

    var data = ctx.getImageData(0, 0, GRID_COLS, GRID_ROWS).data;
    var values = [];
    for (var i = 0; i < DIMENSION; i++) {
      var r = data[i * 4];
      var g = data[i * 4 + 1];
      var b = data[i * 4 + 2];
      var luminance = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
      values.push(Math.round(luminance * 10000) / 10000);
    }
    return values;
  }

  function descriptorFromVideo(video) {
    if (!video || !video.videoWidth || !video.videoHeight) {
      return Promise.reject(new Error("Kamera belum siap. Tunggu sebentar lalu coba lagi."));
    }
    return Promise.resolve(descriptorFromDrawable(video, video.videoWidth, video.videoHeight));
  }

  function descriptorFromImageElement(img) {
    return new Promise(function (resolve, reject) {
      function compute() {
        try {
          resolve(descriptorFromDrawable(img, img.naturalWidth, img.naturalHeight));
        } catch (err) {
          reject(new Error("Gagal membaca gambar wajah."));
        }
      }
      if (img.complete && img.naturalWidth) {
        compute();
      } else {
        img.onload = compute;
        img.onerror = function () { reject(new Error("Gagal memuat gambar wajah.")); };
      }
    });
  }

  function descriptorFromFile(file) {
    return new Promise(function (resolve, reject) {
      if (!file) {
        reject(new Error("File foto wajah wajib dipilih."));
        return;
      }
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        descriptorFromImageElement(img).then(function (values) {
          URL.revokeObjectURL(url);
          resolve(values);
        }, function (err) {
          URL.revokeObjectURL(url);
          reject(err);
        });
      };
      img.onerror = function () {
        URL.revokeObjectURL(url);
        reject(new Error("Format gambar tidak didukung."));
      };
      img.src = url;
    });
  }

  function requestCamera(video, facingMode) {
    return new Promise(function (resolve, reject) {
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        reject(new Error("Kamera tidak tersedia. Gunakan unggah foto (butuh HTTPS atau localhost)."));
        return;
      }
      navigator.mediaDevices
        .getUserMedia({
          video: { facingMode: facingMode || "user", width: { ideal: 640 }, height: { ideal: 480 } },
          audio: false
        })
        .then(function (stream) {
          video.srcObject = stream;
          video.setAttribute("playsinline", "true");
          video.muted = true;
          var started = false;
          function ready() {
            if (started) return;
            started = true;
            video.play().then(function () { resolve(stream); }, function () { resolve(stream); });
          }
          video.onloadedmetadata = ready;
          if (video.readyState >= 1) ready();
        })
        .catch(function (err) {
          var reason = err && err.name ? err.name : "Error";
          reject(new Error("Tidak dapat mengakses kamera (" + reason + "). Gunakan unggah foto."));
        });
    });
  }

  function stopCamera(stream) {
    if (!stream) return;
    stream.getTracks().forEach(function (track) { track.stop(); });
  }

  function captureFrameToFile(video, filename) {
    return new Promise(function (resolve, reject) {
      if (!video || !video.videoWidth) {
        reject(new Error("Kamera belum siap."));
        return;
      }
      var canvas = document.createElement("canvas");
      canvas.width = video.videoWidth;
      canvas.height = video.videoHeight;
      canvas.getContext("2d").drawImage(video, 0, 0, canvas.width, canvas.height);
      canvas.toBlob(function (blob) {
        if (!blob) {
          reject(new Error("Gagal mengambil foto."));
          return;
        }
        var file = new File([blob], filename || "snapshot.jpg", { type: "image/jpeg" });
        resolve(file);
      }, "image/jpeg", 0.85);
    });
  }

  function setFileInput(input, file, silent) {
    if (!input || !file) return false;
    try {
      var dt = new DataTransfer();
      dt.items.add(file);
      input.files = dt.files;
      if (silent !== true) {
        input.dispatchEvent(new Event("change", { bubbles: true }));
      }
      return true;
    } catch (err) {
      return false;
    }
  }

  window.FaceEngine = {
    dimension: DIMENSION,
    descriptorFromVideo: descriptorFromVideo,
    descriptorFromFile: descriptorFromFile,
    descriptorFromImageElement: descriptorFromImageElement,
    requestCamera: requestCamera,
    stopCamera: stopCamera,
    captureFrameToFile: captureFrameToFile,
    setFileInput: setFileInput
  };
})();
