/**
 * Kuveyt Türk receipt form.
 */
(function () {
  "use strict";

  var form = document.getElementById("hub-kt-form");
  if (!form) {
    return;
  }

  var cfg = window.hubKtPay || {};
  var number = document.getElementById("hub-kt-number");
  var exp = document.getElementById("hub-kt-exp");
  var inst = document.getElementById("hub-kt-inst");
  var err = document.getElementById("hub-kt-err");
  var submit = document.getElementById("hub-kt-submit");
  var checkedOnus = false;

  function showErr(msg) {
    if (!err) {
      return;
    }
    err.hidden = !msg;
    err.textContent = msg || "";
  }

  function digits(value) {
    return String(value || "").replace(/\D+/g, "");
  }

  if (number) {
    number.addEventListener("input", function () {
      var raw = digits(number.value).slice(0, 16);
      var parts = raw.match(/.{1,4}/g);
      number.value = parts ? parts.join(" ") : "";
      checkedOnus = false;
      if (inst) {
        inst.hidden = true;
      }
      if (cfg.needOnus && raw.length >= 8) {
        checkOnus(raw);
      }
    });
  }

  if (exp) {
    exp.addEventListener("input", function () {
      var raw = digits(exp.value).slice(0, 4);
      exp.value = raw.length > 2 ? raw.slice(0, 2) + "/" + raw.slice(2) : raw;
    });
  }

  function checkOnus(card) {
    if (!cfg.ajax || checkedOnus) {
      return;
    }
    checkedOnus = true;
    var body = new FormData();
    body.append("action", "hub_kt_onus");
    body.append("nonce", cfg.nonce || "");
    body.append("card", card);
    fetch(cfg.ajax, { method: "POST", body: body, credentials: "same-origin" })
      .then(function (res) {
        return res.json();
      })
      .then(function (json) {
        if (inst && json && json.success && json.data && json.data.onus) {
          inst.hidden = false;
        }
      })
      .catch(function () {
        checkedOnus = false;
      });
  }

  form.addEventListener("submit", function (event) {
    var holder = (document.getElementById("hub-kt-holder") || {}).value || "";
    var pan = digits((number && number.value) || "");
    var date = (exp && exp.value) || "";
    var cvv = digits((document.getElementById("hub-kt-cvv") || {}).value || "");
    var parts = date.split("/");

    if (!holder.trim()) {
      event.preventDefault();
      showErr("Kart üzerindeki adı girin.");
      return;
    }
    if (pan.length < 15) {
      event.preventDefault();
      showErr("Kart numarasını kontrol edin.");
      return;
    }
    if (!parts[0] || !parts[1] || parts[0].length !== 2 || parts[1].length !== 2) {
      event.preventDefault();
      showErr("Son kullanma tarihi AA/YY olmalı.");
      return;
    }
    if (cvv.length < 3) {
      event.preventDefault();
      showErr("CVV bilgisini girin.");
      return;
    }
    if (inst && !inst.hidden && cfg.needOnus) {
      var picked = form.querySelector('input[name="installment"]:checked');
      if (!picked) {
        event.preventDefault();
        showErr("Taksit seçin.");
        return;
      }
    }
    showErr("");
    if (submit) {
      submit.disabled = true;
    }
  });
})();
