(function () {
  function boot() {
    var root = document.getElementById("hub-otp");
    if (!root) return;

    var tokenInput = document.getElementById("hub_otp_token");
    var codeHidden = document.getElementById("hub_otp_code");
    var digits = root.querySelectorAll(".hub-otp__digit");
    var stage = document.getElementById("hub-otp-stage");
    var panel = root.querySelector('[data-view="verify"]');
    var resend = document.getElementById("hub-otp-resend");
    var resendWait = document.getElementById("hub-otp-resend-wait");
    var submitBtn = document.getElementById("hub-otp-submit");
    var rememberEl = document.getElementById("hub-otp-remember");
    var errEl = document.getElementById("hub-otp-error");
    var verifyPanel = root.querySelector('[data-view="verify"]');
    var successPanel = root.querySelector('[data-view="success"]');
    var active = root.getAttribute("data-active") === "1" || (tokenInput && tokenInput.value);
    var busy = false;
    var cooldownTimer = null;
    var cfg = window.hubOtp || {};
    var cooldownSec = parseInt(cfg.cooldown, 10) || 60;

    if (active) {
      enterOtpMode();
      startCooldown(cooldownSec);
    }

    digits.forEach(function (el, idx) {
      el.addEventListener("input", function () {
        var v = el.value.replace(/\D/g, "");
        if (v.length > 1) {
          distribute(v, idx);
          return;
        }
        el.value = v;
        el.classList.toggle("is-filled", !!v);
        if (el.parentElement && el.parentElement.classList.contains("hub-otp__cell")) {
          el.parentElement.classList.toggle("is-filled", !!v);
        }
        if (v && idx < digits.length - 1) {
          digits[idx + 1].focus();
        }
        maybeVerify(false);
      });

      el.addEventListener("keydown", function (e) {
        if (e.key === "Backspace" && !el.value && idx > 0) {
          digits[idx - 1].focus();
          digits[idx - 1].value = "";
          digits[idx - 1].classList.remove("is-filled");
          if (digits[idx - 1].parentElement) {
            digits[idx - 1].parentElement.classList.remove("is-filled");
          }
        }
        if (e.key === "ArrowLeft" && idx > 0) {
          digits[idx - 1].focus();
        }
        if (e.key === "ArrowRight" && idx < digits.length - 1) {
          digits[idx + 1].focus();
        }
        if (e.key === "Enter") {
          e.preventDefault();
          maybeVerify(true);
        }
      });

      el.addEventListener("paste", function (e) {
        e.preventDefault();
        var text = (e.clipboardData || window.clipboardData).getData("text") || "";
        distribute(text.replace(/\D/g, ""), idx);
      });

      el.addEventListener("focus", function () {
        el.select();
      });
    });

    if (submitBtn) {
      submitBtn.addEventListener("click", function () {
        maybeVerify(true);
      });
    }

    if (resend) {
      resend.addEventListener("click", function () {
        var token = tokenInput ? tokenInput.value : "";
        if (!token || !cfg.ajax || resend.disabled) return;
        resend.disabled = true;
        resend.textContent = (cfg.i18n && cfg.i18n.sending) || "Gönderiliyor…";
        var fd = new FormData();
        fd.append("action", "hub_otp_resend");
        fd.append("nonce", cfg.nonce || "");
        fd.append("token", token);
        fetch(cfg.ajax, { method: "POST", body: fd, credentials: "same-origin" })
          .then(function (r) {
            return r.json();
          })
          .then(function (res) {
            if (res.success) {
              if (res.data && res.data.token && tokenInput) {
                tokenInput.value = res.data.token;
              }
              resetStage();
              clearDigits();
              hideError();
              startCooldown(cooldownSec);
              if (digits[0]) digits[0].focus();
            } else {
              showError(res.data || "Hata");
              resend.textContent = (cfg.i18n && cfg.i18n.resend) || "Kodu yeniden gönder";
              resend.disabled = false;
              resend.hidden = false;
              if (resendWait) resendWait.hidden = true;
            }
          })
          .catch(function () {
            showError("Bağlantı hatası");
            resend.textContent = (cfg.i18n && cfg.i18n.resend) || "Kodu yeniden gönder";
            resend.disabled = false;
            resend.hidden = false;
            if (resendWait) resendWait.hidden = true;
          });
      });
    }

    function setStage(mode) {
      if (!stage) return;
      stage.classList.remove("is-spin", "is-ok", "is-fail");
      if (mode && mode !== "idle") {
        stage.classList.add("is-" + mode);
      }
      if (panel) {
        panel.classList.toggle("is-busy", mode === "spin" || mode === "ok");
      }
    }

    function resetStage() {
      setStage("idle");
      if (panel) panel.classList.remove("is-busy");
      digits.forEach(function (d) {
        d.disabled = false;
      });
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.textContent = (cfg.i18n && cfg.i18n.submit) || "Doğrula ve devam et";
      }
    }

    function startCooldown(seconds) {
      if (cooldownTimer) {
        clearInterval(cooldownTimer);
        cooldownTimer = null;
      }
      var left = seconds;
      if (resend) {
        resend.hidden = true;
        resend.disabled = true;
      }
      if (resendWait) {
        resendWait.hidden = false;
        paintWait(left);
      }
      cooldownTimer = setInterval(function () {
        left -= 1;
        if (left <= 0) {
          clearInterval(cooldownTimer);
          cooldownTimer = null;
          if (resendWait) resendWait.hidden = true;
          if (resend) {
            resend.hidden = false;
            resend.disabled = false;
            resend.textContent = (cfg.i18n && cfg.i18n.resend) || "Kodu yeniden gönder";
          }
          return;
        }
        paintWait(left);
      }, 1000);
    }

    function paintWait(left) {
      if (!resendWait) return;
      var m = Math.floor(left / 60);
      var s = left % 60;
      var stamp = m + ":" + (s < 10 ? "0" : "") + s;
      var tpl = (cfg.i18n && cfg.i18n.resendWait) || "Kod gelmedi mi? %s sonra tekrar gönder";
      resendWait.textContent = tpl.replace("%s", stamp);
    }

    function enterOtpMode() {
      root.hidden = false;
      root.setAttribute("data-active", "1");
      document.documentElement.classList.add("hub-otp-html");
      document.body.classList.add("hub-otp-step");

      var loginForm = document.getElementById("loginform");
      if (loginForm) {
        loginForm.classList.add("hub-otp-step-form");
      }

      var wcForm = document.querySelector("form.woocommerce-form-login");
      if (wcForm) {
        wcForm.classList.add("hub-otp-step-form");
      }

      document.querySelectorAll(".woocommerce-error, .woocommerce-message, .woocommerce-info").forEach(function (n) {
        if (!n.textContent.trim() || /doğrulama|otp|kod/i.test(n.textContent)) {
          n.style.display = "none";
        }
      });

      if (digits[0]) {
        setTimeout(function () {
          digits[0].focus();
        }, 50);
      }
    }

    function distribute(text, start) {
      var chars = String(text).replace(/\D/g, "").split("");
      for (var i = 0; i < digits.length - start; i++) {
        var d = digits[start + i];
        d.value = chars[i] || "";
        d.classList.toggle("is-filled", !!d.value);
        if (d.parentElement && d.parentElement.classList.contains("hub-otp__cell")) {
          d.parentElement.classList.toggle("is-filled", !!d.value);
        }
      }
      var next = Math.min(start + chars.length, digits.length - 1);
      digits[next].focus();
      maybeVerify(false);
    }

    function codeValue() {
      var out = "";
      digits.forEach(function (d) {
        out += d.value || "";
      });
      return out;
    }

    function clearDigits() {
      digits.forEach(function (d) {
        d.value = "";
        d.classList.remove("is-filled");
        d.disabled = false;
        if (d.parentElement && d.parentElement.classList.contains("hub-otp__cell")) {
          d.parentElement.classList.remove("is-filled");
        }
      });
      if (codeHidden) codeHidden.value = "";
    }

    function maybeVerify(force) {
      var code = codeValue();
      if (codeHidden) codeHidden.value = code;
      if (busy) return;
      if (code.length < digits.length) {
        if (force) {
          showError((cfg.i18n && cfg.i18n.needCode) || "6 haneli kodu girin.");
        }
        return;
      }
      verify(code);
    }

    function verify(code) {
      if (!cfg.ajax || !tokenInput || !tokenInput.value) return;
      busy = true;
      hideError();
      digits.forEach(function (d) {
        d.disabled = true;
        d.blur();
      });
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = (cfg.i18n && cfg.i18n.verifying) || "Doğrulanıyor…";
      }
      setStage("spin");

      var fd = new FormData();
      fd.append("action", "hub_otp_verify");
      fd.append("nonce", cfg.nonce || "");
      fd.append("token", tokenInput.value);
      fd.append("code", code);
      fd.append("redirect", cfg.redirect || "");
      fd.append("remember", rememberEl && rememberEl.checked ? "1" : "0");

      var started = Date.now();
      var minSpin = 700;

      fetch(cfg.ajax, { method: "POST", body: fd, credentials: "same-origin" })
        .then(function (r) {
          return r.json();
        })
        .then(function (res) {
          var wait = Math.max(0, minSpin - (Date.now() - started));
          setTimeout(function () {
            if (res.success) {
              setStage("ok");
              setTimeout(function () {
                if (verifyPanel) verifyPanel.hidden = true;
                if (successPanel) successPanel.hidden = false;
                setTimeout(function () {
                  window.location.href = (res.data && res.data.redirect) || cfg.redirect || "/";
                }, 700);
              }, 650);
            } else {
              setStage("fail");
              setTimeout(function () {
                busy = false;
                resetStage();
                showError(res.data || "Kod hatalı");
                clearDigits();
                if (digits[0]) digits[0].focus();
              }, 850);
            }
          }, wait);
        })
        .catch(function () {
          var wait = Math.max(0, minSpin - (Date.now() - started));
          setTimeout(function () {
            setStage("fail");
            setTimeout(function () {
              busy = false;
              resetStage();
              showError("Bağlantı hatası");
            }, 850);
          }, wait);
        });
    }

    function showError(msg) {
      if (!errEl) return;
      errEl.hidden = false;
      errEl.textContent = msg;
    }

    function hideError() {
      if (!errEl) return;
      errEl.hidden = true;
      errEl.textContent = "";
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
