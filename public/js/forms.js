/**
 * Webify Forms — front submit.
 */
(function () {
  "use strict";

  function closestForm(el) {
    return el && el.closest ? el.closest(".hub-form") : null;
  }

  function showMsg(root, text, ok) {
    var box = root.querySelector(".hub-form__flash");
    if (!box) {
      box = document.createElement("div");
      box.className = "hub-form__flash hub-form__msg";
      root.insertBefore(box, root.firstChild);
    }
    box.className = "hub-form__flash hub-form__msg " + (ok ? "hub-form__msg--ok" : "hub-form__msg--err");
    box.textContent = text || "";
    box.hidden = !text;
  }

  function onSubmit(e) {
    var form = e.target;
    if (!form || !form.classList || !form.classList.contains("hub-form__el")) return;
    e.preventDefault();

    var root = closestForm(form);
    if (!root || root.getAttribute("data-busy") === "1") return;

    var cfg = window.hubForms || {};
    var btn = form.querySelector(".hub-form__submit");
    var fd = new FormData(form);
    fd.append("action", "hub_form_submit");
    fd.append("_ajax_nonce", cfg.nonce || "");

    root.setAttribute("data-busy", "1");
    if (btn) {
      btn.disabled = true;
      btn.setAttribute("data-label", btn.textContent);
      btn.textContent = cfg.sending || "Gönderiliyor…";
    }
    showMsg(root, "", true);

    fetch(cfg.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: fd,
      credentials: "same-origin",
    })
      .then(function (r) {
        return r.json();
      })
      .then(function (res) {
        if (res && res.success) {
          var msg = (res.data && res.data.message) || cfg.success || "Teşekkürler!";
          showMsg(root, msg, true);
          root.classList.add("is-success");
          form.reset();
        } else {
          var err =
            (res && res.data && (res.data.message || res.data)) ||
            cfg.error ||
            "Gönderilemedi.";
          showMsg(root, typeof err === "string" ? err : "Gönderilemedi.", false);
        }
      })
      .catch(function () {
        showMsg(root, cfg.error || "Bağlantı hatası.", false);
      })
      .finally(function () {
        root.removeAttribute("data-busy");
        if (btn) {
          btn.disabled = false;
          btn.textContent = btn.getAttribute("data-label") || btn.textContent;
        }
      });
  }

  document.addEventListener("submit", onSubmit, true);
})();
