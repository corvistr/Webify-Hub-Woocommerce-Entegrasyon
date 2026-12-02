(function () {
  function boot() {
    var wrap = document.querySelectorAll('.hub-addon[data-context="cart"]');
    if (!wrap.length) return;

    wrap.forEach(function (el) {
      el.addEventListener("click", function (e) {
        var btn = e.target.closest(".hub-addon__add-btn");
        if (!btn) return;
        e.preventDefault();

        var card = btn.closest(".hub-addon__card--cart");
        if (!card) return;

        var addonId = card.getAttribute("data-addon-id");
        if (!addonId) return;

        btn.disabled = true;
        btn.textContent = "Ekleniyor…";

        var fd = new FormData();
        fd.append("action", "hub_addon_cart_add");
        fd.append("nonce", window.hubAddon.nonce);
        fd.append("addon_id", addonId);

        fetch(window.hubAddon.ajax, {
          method: "POST",
          body: fd,
          credentials: "same-origin",
        })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (res.success) {
              btn.textContent = "✓ Eklendi";
              btn.classList.add("hub-addon__add-btn--done");
              setTimeout(function () {
                location.reload();
              }, 800);
            } else {
              btn.textContent = res.data || "Hata";
              btn.disabled = false;
            }
          })
          .catch(function () {
            btn.textContent = "Hata";
            btn.disabled = false;
          });
      });
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
