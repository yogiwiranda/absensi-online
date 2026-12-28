(function () {
  "use strict";

  function showToast(message, type) {
    var existing = document.querySelectorAll(".toast.js-toast");
    existing.forEach(function (node) { node.remove(); });

    var toast = document.createElement("div");
    toast.className = "toast js-toast toast-" + (type || "info");
    toast.setAttribute("role", "status");
    toast.textContent = message;
    document.body.appendChild(toast);

    window.setTimeout(function () {
      toast.style.transition = "opacity .3s ease, transform .3s ease";
      toast.style.opacity = "0";
      toast.style.transform = "translate(-50%, -12px)";
      window.setTimeout(function () { toast.remove(); }, 320);
    }, 3200);
  }

  window.absToast = showToast;

  window.AbsCamera = {
    request: function (video, facingMode) {
      return new Promise(function (resolve, reject) {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
          reject(new Error("Kamera tidak tersedia di browser ini. Gunakan HTTPS atau localhost."));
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
            reject(new Error("Tidak dapat mengakses kamera (" + reason + "). Pastikan izin kamera aktif dan akses HTTPS atau localhost."));
          });
      });
    },
    stop: function (stream) {
      if (!stream) return;
      stream.getTracks().forEach(function (track) { track.stop(); });
    },
    captureDataUrl: function (video, quality) {
      if (!video || !video.videoWidth || !video.videoHeight) {
        throw new Error("Kamera belum siap.");
      }
      var maxSide = 1280;
      var scale = Math.min(1, maxSide / Math.max(video.videoWidth, video.videoHeight));
      var width = Math.max(1, Math.round(video.videoWidth * scale));
      var height = Math.max(1, Math.round(video.videoHeight * scale));
      var canvas = document.createElement("canvas");
      canvas.width = width;
      canvas.height = height;
      canvas.getContext("2d").drawImage(video, 0, 0, width, height);
      return canvas.toDataURL("image/jpeg", typeof quality === "number" ? quality : 0.85);
    }
  };

  var FLASH_TITLES = {
    success: "Berhasil",
    danger: "Gagal",
    warning: "Perhatian",
    info: "Informasi"
  };

  var FLASH_ICONS = {
    success: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-6 w-6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>',
    danger: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-6 w-6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9.75 9.75l4.5 4.5m0-4.5-4.5 4.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>',
    warning: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-6 w-6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/></svg>',
    info: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-6 w-6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/></svg>'
  };

  var FLASH_ICON_CLASSES = {
    success: "flash-modal-icon flash-modal-icon-success",
    danger: "flash-modal-icon flash-modal-icon-danger",
    warning: "flash-modal-icon flash-modal-icon-warning",
    info: "flash-modal-icon flash-modal-icon-info"
  };

  var flashModalState = null;

  function closeFlashModal() {
    var state = flashModalState;
    if (!state || state.closing) return;
    state.closing = true;
    window.clearTimeout(state.timer);
    document.removeEventListener("keydown", state.onKeydown);
    state.mask.classList.remove("is-shown");
    window.setTimeout(function () {
      state.mask.remove();
      if (flashModalState === state) {
        flashModalState = null;
        document.body.style.overflow = state.previousOverflow;
        if (state.previousFocus && typeof state.previousFocus.focus === "function") {
          state.previousFocus.focus();
        }
      }
    }, 220);
  }

  function showFlashModal(message, type) {
    var allowed = ["success", "danger", "warning", "info"];
    var normalized = allowed.indexOf(type) !== -1 ? type : "info";

    if (flashModalState) {
      var old = flashModalState;
      window.clearTimeout(old.timer);
      document.removeEventListener("keydown", old.onKeydown);
      old.mask.remove();
      flashModalState = null;
      document.body.style.overflow = old.previousOverflow;
    }

    var previousFocus = document.activeElement;
    var previousOverflow = document.body.style.overflow;
    var modalId = "flashModal" + Date.now();

    var mask = document.createElement("div");
    mask.className = "flash-modal-mask";
    mask.setAttribute("role", "alertdialog");
    mask.setAttribute("aria-modal", "true");
    mask.setAttribute("aria-labelledby", modalId + "Title");
    mask.setAttribute("aria-describedby", modalId + "Message");
    mask.innerHTML =
      '<div class="flash-modal-card">' +
      '<div class="' + FLASH_ICON_CLASSES[normalized] + '">' + FLASH_ICONS[normalized] + "</div>" +
      '<p id="' + modalId + 'Title" class="mt-3 text-base font-bold text-slate-900"></p>' +
      '<p id="' + modalId + 'Message" class="mt-1 text-sm leading-relaxed text-slate-600"></p>' +
      '<button type="button" class="btn btn-primary mt-5 w-full" data-flash-close>Tutup</button>' +
      "</div>";
    mask.querySelector("#" + modalId + "Title").textContent = FLASH_TITLES[normalized];
    mask.querySelector("#" + modalId + "Message").textContent = message;

    var state = {
      mask: mask,
      timer: 0,
      closing: false,
      onKeydown: function (event) {
        if (event.key === "Escape") closeFlashModal();
      },
      previousOverflow: previousOverflow,
      previousFocus: previousFocus
    };

    document.body.appendChild(mask);
    document.body.style.overflow = "hidden";
    flashModalState = state;

    document.addEventListener("keydown", state.onKeydown);
    mask.addEventListener("click", function (event) {
      if (event.target === mask) closeFlashModal();
    });
    mask.querySelector("[data-flash-close]").addEventListener("click", closeFlashModal);

    window.requestAnimationFrame(function () {
      if (flashModalState === state) {
        mask.classList.add("is-shown");
        var closeButton = mask.querySelector("[data-flash-close]");
        if (closeButton) closeButton.focus();
      }
    });

    state.timer = window.setTimeout(closeFlashModal, 4000);
  }

  function initFlash() {
    var wrap = document.querySelector("[data-toast-src]");
    if (!wrap) return;
    try {
      var payload = JSON.parse(wrap.getAttribute("data-toast-src"));
      if (payload && payload.message) {
        showFlashModal(payload.message, payload.type || "success");
      }
    } catch (err) {
      // abaikan payload rusak
    }
  }

  function initDrawer() {
    var drawer = document.getElementById("drawer");
    if (!drawer) return;

    document.querySelectorAll("[data-drawer-toggle]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        drawer.hidden = false;
        document.body.style.overflow = "hidden";
      });
    });

    function close() {
      drawer.hidden = true;
      document.body.style.overflow = "";
    }

    drawer.querySelectorAll("[data-drawer-close]").forEach(function (el) {
      el.addEventListener("click", close);
    });

    document.addEventListener("keydown", function (event) {
      if (event.key === "Escape" && !drawer.hidden) close();
    });
  }

  function confirmDialog(message, onConfirm) {
    var mask = document.createElement("div");
    mask.className = "modal-mask";
    mask.innerHTML =
      '<div class="modal-box" role="dialog" aria-modal="true">' +
      '<p class="text-sm font-semibold leading-relaxed text-slate-800"></p>' +
      '<div class="mt-5 flex gap-2">' +
      '<button type="button" class="btn btn-secondary flex-1" data-modal-cancel>Batal</button>' +
      '<button type="button" class="btn btn-danger flex-1" data-modal-ok>Ya, Lanjutkan</button>' +
      "</div></div>";
    mask.querySelector("p").textContent = message;
    document.body.appendChild(mask);

    function close() { mask.remove(); }

    mask.querySelector("[data-modal-cancel]").addEventListener("click", close);
    mask.addEventListener("click", function (event) {
      if (event.target === mask) close();
    });
    mask.querySelector("[data-modal-ok]").addEventListener("click", function () {
      close();
      onConfirm();
    });
  }

  function initConfirm() {
    document.addEventListener("click", function (event) {
      var target = event.target.closest("[data-confirm]");
      if (!target) return;
      if (target.dataset.confirmed === "1") return;

      event.preventDefault();
      var message = target.getAttribute("data-confirm") || "Yakin ingin melanjutkan?";

      confirmDialog(message, function () {
        target.dataset.confirmed = "1";
        if (target.tagName === "A") {
          window.location.href = target.getAttribute("href");
        } else {
          var form = target.closest("form");
          if (form) {
            if (typeof form.requestSubmit === "function") {
              form.requestSubmit(target);
            } else {
              form.submit();
            }
          }
        }
      });
    });
  }

  function initPassword() {
    document.querySelectorAll("[data-pw-toggle]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var selector = btn.getAttribute("data-pw-toggle");
        var input = selector ? document.querySelector(selector) : null;
        if (!input) return;
        input.type = input.type === "password" ? "text" : "password";
      });
    });
  }

  function initCopy() {
    document.querySelectorAll("[data-copy-target]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var selector = btn.getAttribute("data-copy-target");
        var source = selector ? document.querySelector(selector) : null;
        if (!source) return;
        var text = source.value !== undefined ? source.value : source.textContent;
        text = (text || "").trim();

        function done() {
          var original = btn.textContent;
          btn.textContent = "Tersalin!";
          window.setTimeout(function () { btn.textContent = original; }, 1600);
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(done, function () { fallbackCopy(text, done); });
        } else {
          fallbackCopy(text, done);
        }
      });
    });
  }

  function fallbackCopy(text, done) {
    var area = document.createElement("textarea");
    area.value = text;
    area.style.position = "fixed";
    area.style.opacity = "0";
    document.body.appendChild(area);
    area.select();
    try { document.execCommand("copy"); done(); } catch (err) { /* ignore */ }
    area.remove();
  }

  function initSubmitLock() {
    document.addEventListener("submit", function (event) {
      var form = event.target;
      if (!(form instanceof HTMLFormElement)) return;
      if (form.dataset.submitting === "1") {
        event.preventDefault();
        return;
      }
      form.dataset.submitting = "1";
      form.querySelectorAll('button[type="submit"], button:not([type])').forEach(function (btn) {
        window.setTimeout(function () { btn.disabled = true; }, 0);
      });
      window.setTimeout(function () {
        form.dataset.submitting = "0";
        form.querySelectorAll("button").forEach(function (btn) { btn.disabled = false; });
      }, 4000);
    });
  }

  document.addEventListener("DOMContentLoaded", function () {
    initFlash();
    initDrawer();
    initConfirm();
    initPassword();
    initCopy();
    initSubmitLock();
  });
})();
