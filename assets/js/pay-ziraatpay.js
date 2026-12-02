/**
 * ZiraatPay Direct POST 3D form.
 */
(function () {
  "use strict";

  var form = document.getElementById("hub-zp-form");
  if (!form) {
    return;
  }

  var cfg = window.hubZpPay || {};
  var number = document.getElementById("hub-zp-number");
  var exp = document.getElementById("hub-zp-exp");
  var month = document.getElementById("hub-zp-month");
  var year = document.getElementById("hub-zp-year");
  var list = document.getElementById("hub-zp-inst-list");
  var err = document.getElementById("hub-zp-err");
  var submit = document.getElementById("hub-zp-submit");
  var lastBin = "";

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
      if (cfg.installment === "on" && raw.length >= 6) {
        loadInst(raw.slice(0, 8));
      }
    });
  }

  if (exp) {
    exp.addEventListener("input", function () {
      var raw = digits(exp.value).slice(0, 4);
      exp.value = raw.length > 2 ? raw.slice(0, 2) + "/" + raw.slice(2) : raw;
    });
  }

  function loadInst(bin) {
    if (!cfg.ajax || bin === lastBin) {
      return;
    }
    lastBin = bin;
    var body = new FormData();
    body.append("action", "hub_zp_installments");
    body.append("nonce", cfg.nonce || "");
    body.append("bin", bin);
    fetch(cfg.ajax, { method: "POST", body: body, credentials: "same-origin" })
      .then(function (res) {
        return res.json();
      })
      .then(function (json) {
        var counts = json && json.success && json.data ? json.data.counts : [1];
        renderInst(counts);
      })
      .catch(function () {
        lastBin = "";
      });
  }

  function renderInst(counts) {
    if (!list || !counts || counts.length < 2) {
      return;
    }
    var html = "";
    counts.forEach(function (n, i) {
      var label = n === 1 ? "Tek çekim" : n + " taksit";
      html +=
        '<label class="hub-zp__radio"><input type="radio" name="installmentCount" value="' +
        n +
        '"' +
        (i === 0 ? " checked" : "") +
        " /><span>" +
        label +
        "</span></label>";
    });
    list.innerHTML = html;
  }

  form.addEventListener("submit", function (event) {
    var holder = (document.getElementById("hub-zp-holder") || {}).value || "";
    var pan = digits((number && number.value) || "");
    var date = (exp && exp.value) || "";
    var cvv = digits((document.getElementById("hub-zp-cvv") || {}).value || "");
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

    if (number) {
      number.value = pan;
    }
    if (month) {
      month.value = parts[0];
    }
    if (year) {
      year.value = "20" + parts[1];
    }

    showErr("");
    if (submit) {
      submit.disabled = true;
    }
  });
})();
