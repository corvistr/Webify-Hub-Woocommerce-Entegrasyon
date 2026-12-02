/**
 * Webify Captcha boot (reCAPTCHA v3 token inject).
 */
(function () {
  "use strict";

  var cfg = window.hubCaptcha || {};
  if (!cfg.provider || cfg.provider !== "recaptcha_v3" || !cfg.siteKey) {
    return;
  }

  function fill(token) {
    document.querySelectorAll(".hub-captcha-v3").forEach(function (el) {
      el.value = token || "";
    });
  }

  function run(action) {
    if (!window.grecaptcha || !grecaptcha.execute) return;
    grecaptcha.ready(function () {
      grecaptcha
        .execute(cfg.siteKey, { action: action || cfg.action || "hub_form" })
        .then(fill)
        .catch(function () {
          fill("");
        });
    });
  }

  function bindForms() {
    document.querySelectorAll("form").forEach(function (form) {
      if (!form.querySelector(".hub-captcha-v3")) return;
      form.addEventListener(
        "submit",
        function (e) {
          var input = form.querySelector(".hub-captcha-v3");
          if (input && input.value) return;
          e.preventDefault();
          if (!window.grecaptcha || !grecaptcha.execute) {
            form.submit();
            return;
          }
          grecaptcha.ready(function () {
            grecaptcha
              .execute(cfg.siteKey, { action: cfg.action || "hub_form" })
              .then(function (token) {
                fill(token);
                if (typeof form.requestSubmit === "function") {
                  form.requestSubmit();
                } else {
                  HTMLFormElement.prototype.submit.call(form);
                }
              });
          });
        },
        true
      );
    });
  }

  function boot() {
    run(cfg.action || "hub_form");
    bindForms();
    // Refresh token periodically (tokens expire ~2 min).
    setInterval(function () {
      run(cfg.action || "hub_form");
    }, 90 * 1000);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
