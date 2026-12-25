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

  function initFlash() {
    var wrap = document.querySelector("[data-toast-src]");
    if (!wrap) return;
    try {
      var payload = JSON.parse(wrap.getAttribute("data-toast-src"));
      if (payload && payload.message) {
        showToast(payload.message, payload.type || "success");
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
