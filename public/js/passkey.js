/**
 * Webify Passkey — WebAuthn client.
 */
(function () {
  "use strict";

  var cfg = window.hubPasskey || {};

  function $(id) {
    return document.getElementById(id);
  }

  function i18n(key, fallback) {
    return (cfg.i18n && cfg.i18n[key]) || fallback;
  }

  function b64urlToBuf(b64url) {
    if (!b64url) return new ArrayBuffer(0);
    if (b64url instanceof ArrayBuffer) return b64url;
    if (ArrayBuffer.isView(b64url)) return b64url.buffer;
    var s = String(b64url).replace(/-/g, "+").replace(/_/g, "/");
    while (s.length % 4) s += "=";
    var bin = atob(s);
    var out = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
    return out.buffer;
  }

  function bufToB64url(buf) {
    var bytes = new Uint8Array(buf);
    var str = "";
    for (var i = 0; i < bytes.length; i++) str += String.fromCharCode(bytes[i]);
    return btoa(str).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/g, "");
  }

  function prepareCreate(options) {
    var pk = options.publicKey || options;
    pk.challenge = b64urlToBuf(pk.challenge);
    if (pk.user && pk.user.id) pk.user.id = b64urlToBuf(pk.user.id);
    if (pk.excludeCredentials) {
      pk.excludeCredentials = pk.excludeCredentials.map(function (c) {
        return { type: c.type, id: b64urlToBuf(c.id), transports: c.transports };
      });
    }
    return { publicKey: pk };
  }

  function prepareGet(options) {
    var pk = options.publicKey || options;
    pk.challenge = b64urlToBuf(pk.challenge);
    if (pk.allowCredentials) {
      pk.allowCredentials = pk.allowCredentials.map(function (c) {
        return { type: c.type, id: b64urlToBuf(c.id), transports: c.transports };
      });
    }
    return { publicKey: pk };
  }

  function post(action, data) {
    var fd = new FormData();
    fd.append("action", action);
    fd.append("nonce", cfg.nonce || "");
    Object.keys(data || {}).forEach(function (k) {
      if (data[k] !== undefined && data[k] !== null) fd.append(k, data[k]);
    });
    return fetch(cfg.ajax, { method: "POST", body: fd, credentials: "same-origin" }).then(function (r) {
      return r.json();
    });
  }

  function showMsg(el, text, ok) {
    if (!el) return;
    el.hidden = false;
    el.textContent = text;
    el.classList.toggle("is-ok", !!ok);
    el.classList.toggle("is-err", !ok);
  }

  function supported() {
    return window.PublicKeyCredential && navigator.credentials && navigator.credentials.create;
  }

  function bootLogin() {
    var root = $("hub-passkey");
    if (!root) return;

    var pending = root.getAttribute("data-pending") === "1";
    var loginBtn = $("hub-passkey-login");
    var verifyBtn = $("hub-passkey-verify");
    var panel = $("hub-passkey-2fa");
    var err = $("hub-passkey-error");
    var loginErr = $("hub-passkey-login-error");
    var userField = $("hub-passkey-user");
    var token = cfg.token || "";

    if (pending) {
      document.body.classList.add("hub-passkey-step");
      if (panel) panel.hidden = false;
    }

    // Prefill from WP username field if present.
    var wpUser = $("user_login");
    if (userField && wpUser && wpUser.value && !userField.value) {
      userField.value = wpUser.value;
    }

    if (loginBtn) {
      loginBtn.addEventListener("click", function () {
        doGet("passwordless", loginBtn, loginErr || err);
      });
    }
    if (userField) {
      userField.addEventListener("keydown", function (e) {
        if (e.key === "Enter") {
          e.preventDefault();
          if (loginBtn) loginBtn.click();
        }
      });
    }
    if (verifyBtn) {
      verifyBtn.addEventListener("click", function () {
        doGet("2fa", verifyBtn, err);
      });
      if (pending) {
        setTimeout(function () {
          verifyBtn.click();
        }, 400);
      }
    }
  }

  function doGet(mode, btn, errEl) {
    if (!supported()) {
      showMsg(errEl, i18n("unsupported", "Passkey desteklenmiyor"), false);
      return;
    }

    var payload = { mode: mode === "2fa" ? "2fa" : "passwordless", token: cfg.token || "" };
    if (mode !== "2fa") {
      var userField = $("hub-passkey-user");
      var wpUser = $("user_login");
      var login = (userField && userField.value ? userField.value : "") || (wpUser && wpUser.value ? wpUser.value : "");
      login = String(login).trim();
      if (!login) {
        showMsg(errEl, i18n("needUser", "Önce kullanıcı adı veya e-posta yazın."), false);
        if (userField) userField.focus();
        else if (wpUser) wpUser.focus();
        return;
      }
      payload.login = login;
    }

    var label = btn ? btn.textContent : "";
    if (btn) {
      btn.disabled = true;
      btn.textContent = i18n("working", "Passkey bekleniyor…");
    }
    if (errEl) errEl.hidden = true;

    post("hub_passkey_login_args", payload)
      .then(function (res) {
        if (!res.success) throw new Error(res.data || "Hata");
        return navigator.credentials.get(prepareGet(res.data.options)).then(function (cred) {
          return { cred: cred, challengeId: res.data.challengeId };
        });
      })
      .then(function (pack) {
        var cred = pack.cred;
        if (!cred) throw new Error(i18n("cancelled", "İptal"));
        var resp = cred.response;
        var action = mode === "2fa" ? "hub_passkey_verify" : "hub_passkey_login";
        return post(action, {
          challenge_id: pack.challengeId,
          id: bufToB64url(cred.rawId),
          clientDataJSON: bufToB64url(resp.clientDataJSON),
          authenticatorData: bufToB64url(resp.authenticatorData),
          signature: bufToB64url(resp.signature),
          userHandle: resp.userHandle ? bufToB64url(resp.userHandle) : "",
          redirect: cfg.redirect || "",
        });
      })
      .then(function (res) {
        if (!res.success) throw new Error(res.data || "Hata");
        window.location.href = (res.data && res.data.redirect) || cfg.redirect || "/";
      })
      .catch(function (e) {
        var msg = e && e.name === "NotAllowedError" ? i18n("cancelled", "İptal") : (e && e.message) || "Hata";
        showMsg(errEl, msg, false);
        if (btn) {
          btn.disabled = false;
          btn.textContent = label;
        }
      });
  }

  function bootProfile() {
    var root = $("hub-passkey-profile");
    if (!root) return;
    var userId = root.getAttribute("data-user") || "0";
    var addBtn = $("hub-passkey-add");
    var list = $("hub-passkey-list");
    var msg = $("hub-passkey-msg");

    function renderKeys(keys) {
      if (!list) return;
      if (!keys || !keys.length) {
        list.innerHTML = '<li class="hub-passkey-list__empty">Henüz passkey yok.</li>';
        return;
      }
      list.innerHTML = keys
        .map(function (k) {
          return (
            "<li data-id=\"" +
            escapeHtml(k.id) +
            "\"><strong>" +
            escapeHtml(k.label) +
            "</strong> <button type=\"button\" class=\"button-link-delete hub-passkey-del\" data-id=\"" +
            escapeHtml(k.id) +
            "\">Sil</button></li>"
          );
        })
        .join("");
      bindDelete();
    }

    function escapeHtml(s) {
      return String(s)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");
    }

    function bindDelete() {
      list.querySelectorAll(".hub-passkey-del").forEach(function (btn) {
        btn.addEventListener("click", function () {
          post("hub_passkey_delete", { user_id: userId, id: btn.getAttribute("data-id") }).then(function (res) {
            if (!res.success) {
              showMsg(msg, res.data || "Hata", false);
              return;
            }
            showMsg(msg, res.data.message || "Silindi", true);
            renderKeys(res.data.keys);
          });
        });
      });
    }

    bindDelete();

    if (addBtn) {
      addBtn.addEventListener("click", function () {
        if (!supported()) {
          showMsg(msg, i18n("unsupported", "Passkey desteklenmiyor"), false);
          return;
        }
        addBtn.disabled = true;
        addBtn.textContent = i18n("working", "Passkey bekleniyor…");
        post("hub_passkey_create_args", { user_id: userId })
          .then(function (res) {
            if (!res.success) throw new Error(res.data || "Hata");
            return navigator.credentials.create(prepareCreate(res.data.options)).then(function (cred) {
              return { cred: cred, challengeId: res.data.challengeId };
            });
          })
          .then(function (pack) {
            var cred = pack.cred;
            if (!cred) throw new Error(i18n("cancelled", "İptal"));
            var resp = cred.response;
            return post("hub_passkey_create", {
              user_id: userId,
              challenge_id: pack.challengeId,
              clientDataJSON: bufToB64url(resp.clientDataJSON),
              attestationObject: bufToB64url(resp.attestationObject),
              label: "",
            });
          })
          .then(function (res) {
            if (!res.success) throw new Error(res.data || "Hata");
            showMsg(msg, res.data.message || "Eklendi", true);
            renderKeys(res.data.keys);
          })
          .catch(function (e) {
            var m = e && e.name === "NotAllowedError" ? i18n("cancelled", "İptal") : (e && e.message) || "Hata";
            showMsg(msg, m, false);
          })
          .then(function () {
            addBtn.disabled = false;
            addBtn.textContent = i18n("add", "Passkey ekle");
          });
      });
    }
  }

  function boot() {
    bootLogin();
    bootProfile();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
