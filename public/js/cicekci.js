(function () {
  var DAYS = ["Pazar","Pazartesi","Salı","Çarşamba","Perşembe","Cuma","Cumartesi"];
  var MONTHS = ["Ocak","Şubat","Mart","Nisan","Mayıs","Haziran","Temmuz","Ağustos","Eylül","Ekim","Kasım","Aralık"];

  function boot() {
    var root = document.getElementById("hub-flower");
    if (!root || root.getAttribute("data-ready") === "1") return;
    root.setAttribute("data-ready", "1");

    var cfg = window.hubFlowerCfg;
    if (!cfg) return;

    var areas    = cfg.areas || [];
    var slots    = cfg.slots || {};
    var horizon  = cfg.horizon || 14;
    var cutoff   = cfg.cutoff || "";
    var minLead  = cfg.minLead || 0;
    var capacity = cfg.capacity || 0;
    var closed   = cfg.closed || [];
    var booked   = cfg.booked || {};

    var loc     = root.querySelector(".hub-flower__loc");
    var where   = root.querySelector(".hub-flower__where");
    var pick    = root.querySelector(".hub-flower__pick");
    var ilSel   = root.querySelector(".hub-flower__il");
    var ilceSel = root.querySelector(".hub-flower__ilce");
    var saveBtn = root.querySelector(".hub-flower__save");
    var warn    = root.querySelector(".hub-flower__warn");
    var when    = root.querySelector(".hub-flower__when");
    var daysEl  = root.querySelector(".hub-flower__days");
    var timesEl = root.querySelector(".hub-flower__times");
    var feeEl   = root.querySelector(".hub-flower__fee");
    var fIl     = root.querySelector('input[name="hub_cicek_il"]');
    var fIlce   = root.querySelector('input[name="hub_cicek_ilce"]');
    var fDate   = root.querySelector('input[name="hub_cicek_date"]');
    var fSlot   = root.querySelector('input[name="hub_cicek_slot"]');
    var noteWrap = root.querySelector(".hub-flower__note");
    var noteArea = noteWrap ? noteWrap.querySelector("textarea") : null;
    var noteCount = noteWrap ? noteWrap.querySelector(".hub-flower__count") : null;

    var activeDate = "";
    var calOpen    = false;

    var closedSet = {};
    for (var ci = 0; ci < closed.length; ci++) closedSet[closed[ci]] = true;

    /* ── Tarih listesi ── */
    var dateList = [];
    var dateMap  = {};

    function freshNow() { return new Date(); }

    function buildDateList() {
      dateList = [];
      dateMap  = {};
      var now = freshNow();
      for (var i = 0; i < horizon; i++) {
        var d = new Date(now.getFullYear(), now.getMonth(), now.getDate() + i);
        var jsDay  = d.getDay();
        var phpN   = jsDay === 0 ? "7" : String(jsDay);
        var dSlots = slots[phpN] || [];

        var ymd = d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate());

        if (closedSet[ymd]) continue;

        if (i < minLead) continue;

        if (!dSlots.length) continue;

        var isTodayFlag = i === 0;
        var pairs = [];
        for (var s = 0; s < dSlots.length; s++) {
          pairs.push(dSlots[s][0] + "-" + dSlots[s][1]);
        }

        var label;
        if (i === 0) label = "Bugün";
        else if (i === 1) label = "Yarın";
        else label = DAYS[jsDay];

        var entry = {
          date: ymd, num: d.getDate(), month: MONTHS[d.getMonth()],
          week: label, pairs: pairs, isToday: isTodayFlag
        };
        dateList.push(entry);
        dateMap[ymd] = entry;
      }
    }

    buildDateList();

    /* ── İl / İlçe ── */
    ilSel.addEventListener("change", function () {
      var list = [], seen = {};
      for (var n = 0; n < areas.length; n++) {
        if (areas[n].il === ilSel.value && !seen[areas[n].ilce]) {
          seen[areas[n].ilce] = 1;
          list.push(areas[n].ilce);
        }
      }
      fillSelect(ilceSel, list, "İlçe seçin");
    });

    /* ── Bu bölgeyi kullan ── */
    saveBtn.addEventListener("click", function (e) {
      e.preventDefault();
      e.stopPropagation();
      if (!ilSel.value || !ilceSel.value) {
        showWarn("Önce il ve ilçe seçin.");
        return;
      }
      fIl.value   = ilSel.value;
      fIlce.value = ilceSel.value;
      where.textContent = ilceSel.value + " / " + ilSel.value;
      loc.hidden  = false;
      pick.hidden = true;
      when.hidden = false;
      hideWarn();
      buildDateList();
      renderDays();
      showFee();
      ajax(ilSel.value, ilceSel.value);
    });

    /* ── Bölge değiştir ── */
    root.querySelector(".hub-flower__clear").addEventListener("click", function (e) {
      e.preventDefault();
      loc.hidden  = true;
      pick.hidden = false;
      when.hidden = true;
      fIl.value = ""; fIlce.value = ""; fDate.value = ""; fSlot.value = "";
      timesEl.innerHTML = "";
      daysEl.innerHTML  = "";
      if (noteWrap) noteWrap.style.display = "none";
      if (feeEl) feeEl.style.display = "none";
      closeCal();
      ajax("", "");
    });

    /* ── Not sayacı ── */
    if (noteArea && noteCount) {
      noteArea.addEventListener("input", function () {
        noteCount.textContent = noteArea.value.length + " / " + noteArea.maxLength;
      });
    }

    /* ── Form guard ── */
    var form = root.parentNode;
    while (form && form.tagName !== "FORM") form = form.parentNode;
    if (form) {
      form.addEventListener("submit", guard);
      var addBtn = form.querySelector(".single_add_to_cart_button");
      if (addBtn) {
        addBtn.addEventListener("click", function (e) { guard(e); });
      }
    }

    /* ── Takvim dışına kapat ── */
    document.addEventListener("click", function (e) {
      if (!calOpen) return;
      if (!root.contains(e.target)) closeCal();
    });

    /* ═══════════ Render ═══════════ */

    function renderDays() {
      daysEl.innerHTML = "";
      closeCal();

      var shown = dateList.slice(0, 2);
      for (var i = 0; i < shown.length; i++) {
        daysEl.appendChild(makeDayBox(shown[i]));
      }
      daysEl.appendChild(makeCalBox());

      if (shown.length) {
        selectDate(shown[0].date);
      }
    }

    function makeDayBox(entry) {
      var div = document.createElement("div");
      div.className = "hub-flower__day";
      div.setAttribute("data-date", entry.date);
      div.innerHTML = '<span>' + esc(entry.week) + '</span><strong>' + esc(entry.num + " " + entry.month) + '</strong>';
      div.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        closeCal();
        selectDate(entry.date);
      });
      return div;
    }

    function makeCalBox() {
      var div = document.createElement("div");
      div.className = "hub-flower__day hub-flower__cal";
      div.innerHTML = '<span>&#128197;</span><strong>Takvim</strong>';
      div.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        toggleCal();
      });
      return div;
    }

    /* ── Takvim dropdown ── */
    function toggleCal() {
      if (calOpen) { closeCal(); return; }
      openCal();
    }

    function openCal() {
      closeCal();
      calOpen = true;
      var panel = document.createElement("div");
      panel.className = "hub-flower__calpanel";

      for (var i = 0; i < dateList.length; i++) {
        var item = document.createElement("div");
        item.className = "hub-flower__calitem";
        if (dateList[i].date === activeDate) item.className += " is-on";
        item.setAttribute("data-date", dateList[i].date);
        item.textContent = dateList[i].num + " " + dateList[i].month + " " + dateList[i].week;
        (function (dt) {
          item.addEventListener("click", function (e) {
            e.preventDefault();
            e.stopPropagation();
            closeCal();
            selectDate(dt);
          });
        })(dateList[i].date);
        panel.appendChild(item);
      }
      daysEl.appendChild(panel);

      var calBox = daysEl.querySelector(".hub-flower__cal");
      if (calBox) calBox.classList.add("is-on");
    }

    function closeCal() {
      calOpen = false;
      var old = daysEl.querySelector(".hub-flower__calpanel");
      if (old) old.parentNode.removeChild(old);
      var calBox = daysEl.querySelector(".hub-flower__cal");
      if (calBox && activeDate) {
        var hasActive = !!daysEl.querySelector('.hub-flower__day[data-date="' + activeDate + '"].is-on');
        if (!hasActive) calBox.classList.remove("is-on");
      }
    }

    /* ── Tarih seç ── */
    function selectDate(date) {
      activeDate = date;
      var boxes = daysEl.querySelectorAll(".hub-flower__day");
      for (var i = 0; i < boxes.length; i++) {
        if (boxes[i].getAttribute("data-date") === date) {
          boxes[i].classList.add("is-on");
        } else if (!boxes[i].classList.contains("hub-flower__cal")) {
          boxes[i].classList.remove("is-on");
        }
      }

      var entry = dateMap[date];
      if (!entry || !entry.pairs.length) {
        fDate.value = ""; fSlot.value = "";
        timesEl.innerHTML = '<p class="hub-flower__closed">Bu gün kapalı</p>';
        return;
      }
      fDate.value = date;
      fSlot.value = "";
      renderSlots(entry);
    }

    /* ── Saat slotları ── */
    function renderSlots(entry) {
      timesEl.innerHTML = "";
      var now = freshNow();
      var curH = pad(now.getHours()) + ":" + pad(now.getMinutes());
      var hasActive = false;

      for (var i = 0; i < entry.pairs.length; i++) {
        var slot = entry.pairs[i];
        var past = false;

        if (entry.isToday) {
          if (cutoff && curH >= cutoff) {
            past = true;
          } else {
            var end = slot.split("-")[1] || "";
            if (end && end <= curH) past = true;
          }
        }

        var full = false;
        if (!past && capacity > 0) {
          var bKey = entry.date + "|" + slot;
          var cnt = booked[bKey] || 0;
          if (cnt >= capacity) full = true;
        }

        var btn = document.createElement("div");
        btn.className = "hub-flower__time" + (past ? " is-past" : "") + (full ? " is-full" : "");
        btn.setAttribute("data-slot", slot);

        if (full) {
          btn.innerHTML = '<span class="hub-flower__slot-label">' + esc(slot) + '</span><small class="hub-flower__slot-tag">Dolu</small>';
        } else {
          btn.innerHTML = '<span class="hub-flower__slot-label">' + esc(slot) + '</span>';
        }

        if (!past && !full) {
          hasActive = true;
          (function (sl, el) {
            el.addEventListener("click", function (e) {
              e.preventDefault();
              e.stopPropagation();
              var all = timesEl.querySelectorAll(".hub-flower__time");
              for (var j = 0; j < all.length; j++) all[j].classList.remove("is-on");
              el.classList.add("is-on");
              fSlot.value = sl;
              if (noteWrap) noteWrap.style.display = "";
            });
          })(slot, btn);
        }
        timesEl.appendChild(btn);
      }

      if (!hasActive) {
        timesEl.innerHTML = '<p class="hub-flower__closed">Bugün için sipariş süresi doldu</p>';
        fDate.value = "";
      }
    }

    /* ── Teslimat ücreti badge ── */
    function showFee() {
      if (!feeEl) return;
      var shipping = getShippingForRegion();
      if (shipping === null) {
        feeEl.style.display = "none";
        return;
      }
      feeEl.style.display = "";
      if (shipping <= 0) {
        feeEl.innerHTML = '<span class="hub-flower__fee-badge hub-flower__fee-free">&#10004; TESLİMAT ÜCRETİ <strong>Ücretsiz</strong></span>';
      } else {
        feeEl.innerHTML = '<span class="hub-flower__fee-badge">TESLİMAT ÜCRETİ <strong>+' + shipping.toFixed(2).replace('.', ',') + ' TL</strong></span>';
      }
    }

    function getShippingForRegion() {
      if (!window.hubFlowerShipping) return null;
      var city = fIl.value;
      if (!city) return null;
      var rates = window.hubFlowerShipping;
      var fold = city.toLocaleLowerCase("tr");
      for (var k in rates) {
        if (rates.hasOwnProperty(k) && k.toLocaleLowerCase("tr") === fold) {
          return parseFloat(rates[k]) || 0;
        }
      }
      return rates["*"] !== undefined ? (parseFloat(rates["*"]) || 0) : null;
    }

    /* ═══════ Yardımcılar ═══════ */

    function fillSelect(sel, values, blank) {
      var html = '<option value="">' + esc(blank) + '</option>';
      for (var i = 0; i < values.length; i++) {
        html += '<option value="' + esc(values[i]) + '">' + esc(values[i]) + '</option>';
      }
      sel.innerHTML = html;
    }

    function showWarn(msg) { warn.hidden = false; warn.textContent = msg; }
    function hideWarn() { warn.hidden = true; }

    function guard(e) {
      if (fIl.value && fIlce.value && fDate.value && fSlot.value) return true;
      if (e && e.preventDefault) { e.preventDefault(); e.stopPropagation(); }
      showWarn("Önce bölge, tarih ve saat seçin.");
      return false;
    }

    function ajax(il, ilce) {
      var url = window.hubFlowerAjax, nonce = window.hubFlowerNonce;
      if (!url || !nonce) return;
      var body = new FormData();
      body.append("action", "hub_cicekci_remember");
      body.append("nonce", nonce);
      body.append("il", il);
      body.append("ilce", ilce);
      if (window.fetch) fetch(url, { method: "POST", body: body, credentials: "same-origin" }).catch(function () {});
    }

    function pad(n) { return n < 10 ? "0" + n : String(n); }
    function esc(v) { return String(v).replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;"); }

    /* ── Kayıtlı bölgeyi otomatik uygula ── */
    function applySaved(s) {
      fIl.value   = s.il;
      fIlce.value = s.ilce;
      where.textContent = s.ilce + " / " + s.il;
      loc.hidden  = false;
      pick.hidden = true;
      when.hidden = false;
      hideWarn();
      buildDateList();
      renderDays();
      showFee();
    }

    if (cfg.saved) {
      applySaved(cfg.saved);
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
