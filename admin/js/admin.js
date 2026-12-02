/**
 * Entegrasyon Merkezi admin UI.
 */
(function () {
  "use strict";

  if (window.__hubEntegrasyonInit) {
    return;
  }
  window.__hubEntegrasyonInit = true;

  function qs(id) {
    return document.getElementById(id);
  }

  function toArray(value) {
    if (!value) {
      return [];
    }
    if (Object.prototype.toString.call(value) === "[object Array]") {
      return value;
    }
    var out = [];
    for (var key in value) {
      if (Object.prototype.hasOwnProperty.call(value, key)) {
        out.push(value[key]);
      }
    }
    return out;
  }

  function init() {
    var boot = window.hubEntegrasyon || {
      restUrl: "",
      nonce: "",
      pluginUrl: "",
      integrations: [],
      groups: {},
      logs: [],
      changelog: [],
      stats: { payment: 0, shipping: 0, invoice: 0, marketplace: 0, sms: 0, special: 0, active: 0, ready: 0 },
    };

    var titles = {
      overview: ["Genel bakış", "Tüm ödeme, kargo, fatura ve mesaj bağlantıları tek panelde."],
      sms: ["Mesajlar", "SMS, e-posta ve Telegram. Sipariş ve pazarlama iletileri."],
      special: ["Özel entegrasyonlar", "WebifySMTP ve mağazaya özel modüller."],
      marketing: ["Pazarlama", "Toplu SMS ve kuponlu toplu mail."],
      payment: ["Ödeme", "QNB, VakıfBank ve Kuveyt Türk sanal POS."],
      shipping: ["Kargo", "Yurtiçi, PTT ve Aras hesaplarını tek yerden yönetin."],
      invoice: ["Fatura", "QNB Dijital Köprü ve GİB e-Arşiv Portal."],
      marketplace: ["Pazaryeri", "Trendyol, Hepsiburada ve Çiçeksepeti bağlantı kartları."],
      orders: ["Siparişler", "Mağaza ve pazaryeri siparişleri. Fatura, açık olan fatura kartından kesilir."],
      catalog: ["Katalog", "WooCommerce kategorisini pazaryerinin en alt kategorisiyle eşleştirin. Ürün gönderme sonraki adımdır."],
      gib: ["GİB", "Bekleyen e-Arşiv taslakları. SMS kodunu yazınca fatura kesilir."],
      logs: ["Kayıtlar", "Son bağlantı, ödeme ve kargo olayları."],
      forms: ["Form Gelen Kutusu", "Doldurulan form gönderimlerini görüntüleyin ve silin."],
      changelog: ["Changelog", "Sürüm notları — bu eklentide yapılan tüm işler."],
    };

    var view = "overview";
    var messageTab = "sms";
    var query = "";
    var current = null;
    var deskChannel = "all";
    var deskData = null;
    var catalogData = null;
    var catalogTimer = null;

    var els = {
      app: qs("hub-app"),
      grid: qs("hub-grid"),
      desk: qs("hub-desk"),
      deskFilters: qs("hub-desk-filters"),
      deskTable: qs("hub-desk-table"),
      stats: qs("hub-stats"),
      logs: qs("hub-logs"),
      formsPanel: qs("hub-forms-panel"),
      changelog: qs("hub-changelog"),
      catalog: qs("hub-catalog"),
      gib: qs("hub-gib"),
      market: qs("hub-market"),
      title: qs("hub-page-title"),
      sub: qs("hub-page-sub"),
      search: qs("hub-search"),
      drawer: qs("hub-drawer"),
      guide: qs("hub-guide"),
      guideTitle: qs("hub-guide-title"),
      guideDesc: qs("hub-guide-desc"),
      guideLogo: qs("hub-guide-logo"),
      guideBody: qs("hub-guide-body"),
      form: qs("hub-settings-form"),
      toast: qs("hub-toast"),
      drawerTitle: qs("hub-drawer-title"),
      drawerDesc: qs("hub-drawer-desc"),
      drawerLogo: qs("hub-drawer-logo"),
      testBtn: qs("hub-test-btn"),
    };

    if (!els.grid || !els.drawer) {
      return;
    }

    if (els.drawer.parentNode !== document.body) {
      document.body.appendChild(els.drawer);
    }
    if (els.toast) {
      document.body.appendChild(els.toast);
    }
    if (els.guide && els.guide.parentNode !== document.body) {
      document.body.appendChild(els.guide);
    }

    function filtered() {
      return toArray(boot.integrations).filter(function (item) {
        if (view !== "overview" && view !== "logs" && view !== "changelog" && view !== "orders" && view !== "catalog" && view !== "gib" && view !== "marketing" && view !== "forms" && item.type !== view) {
          return false;
        }
        if (!query) {
          return true;
        }
        var hay = (item.name + " " + item.description).toLowerCase();
        return hay.indexOf(query) !== -1;
      });
    }

    function badge(item) {
      if (item.status === "coming_soon") {
        return '<span class="hub-badge hub-badge--soon">Yakında</span>';
      }
      if (item.enabled) {
        return '<span class="hub-badge hub-badge--ok">Aktif</span>';
      }
      if (item.configured) {
        return '<span class="hub-badge hub-badge--cfg">Hazır</span>';
      }
      return '<span class="hub-badge hub-badge--off">Kapalı</span>';
    }

    function messageChannel(id) {
      if (id === "mailjet" || id === "sendgrid" || id === "mailgun" || id === "brevo" || id === "amazonses") {
        return "mail";
      }
      if (id === "telegram") {
        return "telegram";
      }
      return "sms";
    }

    function messageTabButton(id, label) {
      return (
        '<button type="button" class="hub-tabs__btn' +
        (messageTab === id ? " is-on" : "") +
        '" data-msg-tab="' +
        id +
        '" role="tab">' +
        label +
        "</button>"
      );
    }

    function typeLabel(type) {
      if (type === "payment") {
        return "Ödeme";
      }
      if (type === "shipping") {
        return "Kargo";
      }
      if (type === "marketplace") {
        return "Pazaryeri";
      }
      if (type === "sms") {
        return "Mesajlar";
      }
      if (type === "special") {
        return "Özel";
      }
      return "Fatura";
    }

    function renderStats() {
      if (!els.stats) {
        return;
      }
      var s = boot.stats || {};
      els.stats.innerHTML = [
        ["Aktif", s.active || 0],
        ["Ödeme", s.payment || 0],
        ["Kargo", s.shipping || 0],
        ["Fatura", s.invoice || 0],
        ["Pazaryeri", s.marketplace || 0],
        ["Mesajlar", s.sms || 0],
        ["Özel", s.special || 0],
      ]
        .map(function (row) {
          return '<article class="hub-stat"><span>' + row[0] + "</span><strong>" + row[1] + "</strong></article>";
        })
        .join("");
    }

    function renderGrid() {
      if (els.formsPanel) {
        els.formsPanel.classList.add("is-hidden");
      }
      if (els.gib) {
        els.gib.classList.add("is-hidden");
      }
      if (els.market) {
        els.market.classList.add("is-hidden");
      }
      if (view === "forms") {
        els.grid.classList.add("is-hidden");
        els.logs.classList.add("is-hidden");
        els.changelog.classList.add("is-hidden");
        els.stats.classList.add("is-hidden");
        if (els.desk) {
          els.desk.classList.add("is-hidden");
        }
        if (els.catalog) {
          els.catalog.classList.add("is-hidden");
        }
        if (els.formsPanel) {
          els.formsPanel.classList.remove("is-hidden");
        }
        loadFormsPanel();
        return;
      }
      if (view === "marketing") {
        els.grid.classList.add("is-hidden");
        els.logs.classList.add("is-hidden");
        els.changelog.classList.add("is-hidden");
        els.stats.classList.add("is-hidden");
        if (els.desk) {
          els.desk.classList.add("is-hidden");
        }
        if (els.catalog) {
          els.catalog.classList.add("is-hidden");
        }
        if (els.market) {
          els.market.classList.remove("is-hidden");
        }
        loadMarketing();
        return;
      }
      if (view === "gib") {
        els.grid.classList.add("is-hidden");
        els.logs.classList.add("is-hidden");
        els.changelog.classList.add("is-hidden");
        els.stats.classList.add("is-hidden");
        if (els.desk) {
          els.desk.classList.add("is-hidden");
        }
        if (els.catalog) {
          els.catalog.classList.add("is-hidden");
        }
        if (els.gib) {
          els.gib.classList.remove("is-hidden");
        }
        loadGib();
        return;
      }
      if (view === "catalog") {
        els.grid.classList.add("is-hidden");
        els.logs.classList.add("is-hidden");
        els.changelog.classList.add("is-hidden");
        els.stats.classList.add("is-hidden");
        if (els.desk) {
          els.desk.classList.add("is-hidden");
        }
        if (els.catalog) {
          els.catalog.classList.remove("is-hidden");
        }
        if (els.search) {
          els.search.placeholder = "Kategori ara…";
        }
        loadCatalog();
        return;
      }
      if (els.catalog) {
        els.catalog.classList.add("is-hidden");
      }
      if (els.search) {
        els.search.placeholder = "Entegrasyon ara…";
      }
      if (view === "orders") {
        els.grid.classList.add("is-hidden");
        els.logs.classList.add("is-hidden");
        els.changelog.classList.add("is-hidden");
        els.stats.classList.add("is-hidden");
        if (els.desk) {
          els.desk.classList.remove("is-hidden");
        }
        loadDesk();
        return;
      }
      if (els.desk) {
        els.desk.classList.add("is-hidden");
      }
      if (view === "logs") {
        els.grid.classList.add("is-hidden");
        els.logs.classList.remove("is-hidden");
        els.changelog.classList.add("is-hidden");
        els.stats.classList.add("is-hidden");
        renderLogs();
        return;
      }
      if (view === "changelog") {
        els.grid.classList.add("is-hidden");
        els.logs.classList.add("is-hidden");
        els.changelog.classList.remove("is-hidden");
        els.stats.classList.add("is-hidden");
        renderChangelog();
        return;
      }
      els.logs.classList.add("is-hidden");
      els.changelog.classList.add("is-hidden");
      els.stats.classList.remove("is-hidden");
      els.grid.classList.remove("is-hidden");

      var items = filtered();
      if (view === "sms") {
        items = items.filter(function (item) {
          return messageChannel(item.id) === messageTab;
        });
      }
      var tabs = "";
      if (view === "sms") {
        tabs =
          '<div class="hub-tabs hub-tabs--span" role="tablist">' +
          messageTabButton("sms", "SMS") +
          messageTabButton("mail", "E-posta") +
          messageTabButton("telegram", "Telegram") +
          "</div>";
      }
      if (!items.length) {
        els.grid.innerHTML =
          tabs +
          '<div class="hub-empty hub-tabs--span">' +
          (view === "sms" ? "Bu sekmede kart yok." : "Eşleşen entegrasyon yok.") +
          "</div>";
        return;
      }

      els.grid.innerHTML =
        tabs +
        items
        .map(function (item) {
          var checked = item.enabled ? "checked" : "";
          var toggleDisabled = item.status === "coming_soon" ? "disabled" : "";
          var id = escapeHtml(item.id);
          return (
            '<article class="hub-card" data-card="' +
            id +
            '" style="--brand:' +
            (item.brand || "") +
            '">' +
            '<div class="hub-card__head">' +
            '<div class="hub-card__ident">' +
            '<img class="hub-logo" src="' +
            (item.logoUrl || "") +
            '" alt="' +
            escapeHtml(item.name) +
            '" width="48" height="48" />' +
            "<div><h3>" +
            escapeHtml(item.name) +
            "</h3>" +
            badge(item) +
            "</div></div>" +
            '<label class="hub-switch"><input type="checkbox" data-toggle="' +
            id +
            '" ' +
            checked +
            " " +
            toggleDisabled +
            " /><span></span></label></div>" +
            "<p>" +
            escapeHtml(item.description) +
            "</p>" +
            '<div class="hub-card__foot">' +
            '<div class="hub-card__actions">' +
            '<button type="button" class="hub-btn hub-btn-settings" data-open="' +
            id +
            "\" onclick=\"window.hubOpenSettings(this.getAttribute('data-open'));return false;\">Ayarlar</button>" +
            '<button type="button" class="hub-btn hub-btn-settings" data-guide="' +
            id +
            "\" onclick=\"window.hubOpenGuide(this.getAttribute('data-guide'));return false;\">Kullanım ve Bilgiler</button>" +
            "</div>" +
            '<span class="hub-muted">' +
            typeLabel(item.type) +
            "</span></div></article>"
          );
        })
        .join("");
    }

    function renderLogs() {
      var rows = toArray(boot.logs).map(function (log) {
        return (
          '<div class="hub-log"><time>' +
          escapeHtml(log.created_at || "") +
          "</time><strong>" +
          escapeHtml(log.integration || "") +
          "</strong><span>" +
          escapeHtml(log.message || "") +
          "</span></div>"
        );
      });
      els.logs.innerHTML = rows.length ? rows.join("") : '<div class="hub-empty">Henüz kayıt yok.</div>';
    }

    var formsSelectedId = null;

    function loadFormsPanel() {
      if (!els.formsPanel) {
        return;
      }
      els.formsPanel.innerHTML = '<div class="hub-empty">Gelen kutusu yükleniyor…</div>';
      apiGet("/forms")
        .then(function (json) {
          boot.forms = json;
          renderFormsPanel();
        })
        .catch(function (err) {
          els.formsPanel.innerHTML = '<div class="hub-empty">' + escapeHtml(err.message || "Yüklenemedi") + "</div>";
        });
    }

    function renderFormsPanel() {
      if (!els.formsPanel) {
        return;
      }
      var data = boot.forms || {};
      var entries = toArray(data.entries);
      var manage = data.manageUrl || "admin.php?page=hub-forms";

      if (!formsSelectedId && entries.length) {
        formsSelectedId = entries[0].id;
      }
      if (formsSelectedId) {
        var still = entries.some(function (e) {
          return e.id === formsSelectedId;
        });
        if (!still) {
          formsSelectedId = entries.length ? entries[0].id : null;
        }
      }

      var selected = null;
      for (var i = 0; i < entries.length; i++) {
        if (entries[i].id === formsSelectedId) {
          selected = entries[i];
          break;
        }
      }

      var listHtml = entries.length
        ? entries
            .map(function (e) {
              var when = e.time ? new Date(e.time * 1000).toLocaleString("tr-TR") : "";
              var active = e.id === formsSelectedId ? " is-active" : "";
              return (
                '<button type="button" class="hub-inbox__item' +
                active +
                '" data-entry="' +
                escapeHtml(e.id) +
                '"><span class="hub-inbox__from">' +
                escapeHtml(e.title || "Form") +
                '</span><span class="hub-inbox__preview">' +
                escapeHtml(e.preview || "—") +
                '</span><time>' +
                escapeHtml(when) +
                "</time></button>"
              );
            })
            .join("")
        : '<div class="hub-empty hub-inbox__empty">Henüz gelen form yok.</div>';

      var detailHtml = "";
      if (!entries.length) {
        detailHtml =
          '<div class="hub-inbox__detail-empty"><p>Form gönderimleri burada listelenir.</p><a class="hub-btn" href="' +
          escapeHtml(manage) +
          '">Form oluştur</a></div>';
      } else if (!selected) {
        detailHtml = '<div class="hub-inbox__detail-empty"><p>Soldan bir gönderim seçin.</p></div>';
      } else {
        var when = selected.time ? new Date(selected.time * 1000).toLocaleString("tr-TR") : "";
        var fields = toArray(selected.values)
          .map(function (row) {
            return (
              '<div class="hub-inbox__field"><span>' +
              escapeHtml(row.label || "") +
              "</span><strong>" +
              escapeHtml(row.value || "—") +
              "</strong></div>"
            );
          })
          .join("");
        detailHtml =
          '<header class="hub-inbox__detail-head"><div><h2>' +
          escapeHtml(selected.title || "Form") +
          "</h2><p>" +
          escapeHtml(when) +
          (selected.ip ? " · IP " + escapeHtml(selected.ip) : "") +
          '</p></div><button type="button" class="hub-btn hub-btn--danger" data-delete-entry="' +
          escapeHtml(selected.id) +
          '">Sil</button></header><div class="hub-inbox__fields">' +
          fields +
          "</div>";
      }

      els.formsPanel.innerHTML =
        '<div class="hub-forms-panel__bar"><div><strong>Form Gelen Kutusu</strong> · ' +
        escapeHtml(String(data.entry_count || entries.length || 0)) +
        " gönderim</div>" +
        '<div class="hub-forms-panel__actions"><button type="button" class="hub-btn hub-btn--ghost" id="hub-inbox-refresh">Yenile</button>' +
        '<a class="hub-btn" href="' +
        escapeHtml(manage) +
        '">Form yöneticisi</a></div></div>' +
        '<div class="hub-inbox"><aside class="hub-inbox__list">' +
        listHtml +
        '</aside><section class="hub-inbox__detail">' +
        detailHtml +
        "</section></div>";

      wireFormsInbox();
    }

    function wireFormsInbox() {
      if (!els.formsPanel) {
        return;
      }
      var refresh = els.formsPanel.querySelector("#hub-inbox-refresh");
      if (refresh) {
        refresh.addEventListener("click", function () {
          loadFormsPanel();
        });
      }
      els.formsPanel.querySelectorAll("[data-entry]").forEach(function (btn) {
        btn.addEventListener("click", function () {
          formsSelectedId = btn.getAttribute("data-entry");
          renderFormsPanel();
        });
      });
      var del = els.formsPanel.querySelector("[data-delete-entry]");
      if (del) {
        del.addEventListener("click", function () {
          var id = del.getAttribute("data-delete-entry");
          if (!id || !window.confirm("Bu gönderimi silmek istiyor musunuz?")) {
            return;
          }
          del.disabled = true;
          apiDelete("/forms/entries/" + encodeURIComponent(id))
            .then(function (json) {
              toast((json && json.message) || "Silindi.");
              if (boot.forms && Array.isArray(boot.forms.entries)) {
                boot.forms.entries = boot.forms.entries.filter(function (e) {
                  return e.id !== id;
                });
                boot.forms.entry_count = boot.forms.entries.length;
              }
              if (formsSelectedId === id) {
                formsSelectedId = null;
              }
              renderFormsPanel();
            })
            .catch(function (err) {
              del.disabled = false;
              toast(err.message || "Silinemedi.");
            });
        });
      }
    }

    function apiDelete(path) {
      return fetch(boot.restUrl + path, {
        method: "DELETE",
        credentials: "same-origin",
        headers: { "X-WP-Nonce": boot.nonce },
      }).then(function (res) {
        return res
          .json()
          .catch(function () {
            return {};
          })
          .then(function (json) {
            if (!res.ok) {
              throw new Error(json.message || "İşlem başarısız");
            }
            return json;
          });
      });
    }

    function renderChangelog() {
      var releases = toArray(boot.changelog);
      if (!releases.length) {
        els.changelog.innerHTML = '<div class="hub-empty">Changelog boş.</div>';
        return;
      }
      els.changelog.innerHTML = releases
        .map(function (release) {
          var sections = toArray(release.sections)
            .map(function (section) {
              var items = toArray(section.items)
                .map(function (item) {
                  return "<li>" + escapeHtml(item) + "</li>";
                })
                .join("");
              return "<h3>" + escapeHtml(section.label) + "</h3><ul>" + items + "</ul>";
            })
            .join("");
          return (
            '<article class="hub-release"><header><strong>v' +
            escapeHtml(release.version) +
            "</strong><time>" +
            escapeHtml(release.date) +
            "</time><span>" +
            escapeHtml(release.title || "") +
            "</span></header>" +
            sections +
            "</article>"
          );
        })
        .join("");
    }

    function loadDesk() {
      if (!els.deskTable) {
        return;
      }
      apiGet("/marketplace-orders")
        .then(function (json) {
          deskData = json;
          paintDesk();
        })
        .catch(function (err) {
          els.deskTable.innerHTML = '<div class="hub-empty">' + escapeHtml(err.message) + "</div>";
        });
    }

    function paintDesk() {
      if (!deskData || !els.deskTable) {
        return;
      }
      var filters = [
        ["all", "Tümü"],
        ["shop", "Mağaza"],
        ["trendyol", "Trendyol"],
        ["hepsiburada", "Hepsiburada"],
        ["ciceksepeti", "Çiçeksepeti"],
        ["amazon", "Amazon"],
        ["n11", "n11"],
        ["idefix", "idefix"],
        ["shopier", "Shopier"],
      ];
      if (els.deskFilters) {
        els.deskFilters.innerHTML = filters
          .map(function (row) {
            var on = deskChannel === row[0] ? " is-on" : "";
            return '<button type="button" class="hub-chip' + on + '" data-desk-channel="' + row[0] + '">' + row[1] + "</button>";
          })
          .join("");
      }
      var providers = toArray(deskData.invoices);
      var rows = toArray(deskData.orders).filter(function (order) {
        return deskChannel === "all" || order.channel === deskChannel;
      });
      if (!rows.length) {
        els.deskTable.innerHTML = '<div class="hub-empty">Bu kanalda sipariş yok.</div>';
        return;
      }
      var body = rows
        .map(function (order) {
          var bill = "";
          if (order.invoiced) {
            bill = escapeHtml(order.invoice);
          } else if (!providers.length) {
            bill = "Fatura kartı açık değil";
          } else {
            var opts = providers
              .map(function (provider) {
                return '<option value="' + escapeHtml(provider.id) + '">' + escapeHtml(provider.name) + "</option>";
              })
              .join("");
            bill =
              '<select class="hub-input hub-desk__select">' +
              opts +
              '</select><button type="button" class="hub-btn hub-btn--primary" data-bill="' +
              escapeHtml(order.id) +
              '">Fatura kes</button>';
          }
          return (
            "<tr><td>" +
            escapeHtml(order.number) +
            "</td><td>" +
            escapeHtml(order.channelLabel) +
            (order.ref ? "<br><span>" + escapeHtml(order.ref) + "</span>" : "") +
            "</td><td>" +
            escapeHtml(order.date) +
            "</td><td>" +
            escapeHtml(order.status) +
            "</td><td>" +
            escapeHtml(order.total) +
            '</td><td class="hub-desk__bill">' +
            bill +
            "</td></tr>"
          );
        })
        .join("");
      els.deskTable.innerHTML =
        '<table class="hub-table"><thead><tr><th>Sipariş</th><th>Kanal</th><th>Tarih</th><th>Durum</th><th>Tutar</th><th>Fatura</th></tr></thead><tbody>' +
        body +
        "</tbody></table>";
    }

    function loadMarketing() {
      if (!els.market || els.market.getAttribute("data-ready") === "1") {
        refreshAudience();
        return;
      }
      els.market.innerHTML =
        '<div class="hub-tabs" role="tablist">' +
        '<button type="button" class="hub-tabs__btn is-on" data-market-tab="sms" role="tab">SMS</button>' +
        '<button type="button" class="hub-tabs__btn" data-market-tab="mail" role="tab">E-posta</button>' +
        "</div>" +
        '<div data-market-pane="sms">' +
        '<form class="hub-market__form" id="hub-market-form">' +
        '<p class="hub-market__note">Ticari ileti, İYS onayı olmayan numaraya gitmez. Sipariş SMS’i bu ekrandan ayrıdır.</p>' +
        '<div class="hub-field"><label for="hub-m-provider">SMS kartı</label><select class="hub-input" id="hub-m-provider"></select></div>' +
        '<div class="hub-field"><label for="hub-m-days">Müşteriler</label><select class="hub-input" id="hub-m-days">' +
        '<option value="30">Son 30 gün</option><option value="90">Son 90 gün</option><option value="365">Son 1 yıl</option><option value="0">Tüm siparişler</option>' +
        "</select></div>" +
        '<div class="hub-field"><label for="hub-m-kind">İçerik</label><select class="hub-input" id="hub-m-kind">' +
        '<option value="ticari">Ticari (İYS)</option><option value="bilgi">Bilgilendirme</option></select></div>' +
        '<div class="hub-field"><label for="hub-m-text">Mesaj</label><textarea class="hub-input" id="hub-m-text" rows="4" maxlength="900"></textarea></div>' +
        '<p class="hub-market__count" id="hub-m-count"></p>' +
        '<button type="submit" class="hub-btn hub-btn--primary" id="hub-m-send">SMS gönder</button>' +
        "</form></div>" +
        '<div data-market-pane="mail" hidden>' +
        '<form class="hub-market__form" id="hub-mail-form">' +
        '<p class="hub-market__note">Açık bir mail kartı gerekir. Ticari mail yalnızca izinli adreslere gitmelidir. {kupon} ve {ad} yerine kupon kodu ve müşteri adı yazılır.</p>' +
        '<div class="hub-field"><label for="hub-e-provider">Mail kartı</label><select class="hub-input" id="hub-e-provider"></select></div>' +
        '<div class="hub-field"><label for="hub-e-days">Müşteriler</label><select class="hub-input" id="hub-e-days">' +
        '<option value="30">Son 30 gün</option><option value="90">Son 90 gün</option><option value="365">Son 1 yıl</option><option value="0">Tüm siparişler</option>' +
        "</select></div>" +
        '<div class="hub-field"><label for="hub-e-subject">Konu</label><input class="hub-input" id="hub-e-subject" type="text" maxlength="200"></div>' +
        '<div class="hub-field"><label for="hub-e-text">Metin</label><textarea class="hub-input" id="hub-e-text" rows="5" maxlength="20000"></textarea></div>' +
        '<div class="hub-field"><label for="hub-e-coupon">Kupon</label><select class="hub-input" id="hub-e-coupon">' +
        '<option value="none">Yok</option><option value="percent">Yüzde</option><option value="fixed">Sabit tutar</option>' +
        "</select></div>" +
        '<div class="hub-field"><label for="hub-e-amount">İndirim</label><input class="hub-input" id="hub-e-amount" type="number" min="0" step="0.01" value="10"></div>' +
        '<div class="hub-field"><label for="hub-e-expire">Kupon süresi (gün, 0 süresiz)</label><input class="hub-input" id="hub-e-expire" type="number" min="0" step="1" value="14"></div>' +
        '<p class="hub-market__count" id="hub-e-count"></p>' +
        '<button type="submit" class="hub-btn hub-btn--primary" id="hub-e-send">Mail gönder</button>' +
        "</form></div>";
      els.market.setAttribute("data-ready", "1");
      els.market.addEventListener("click", function (event) {
        var tab = event.target;
        if (!tab || !tab.getAttribute || !tab.getAttribute("data-market-tab")) {
          return;
        }
        var name = tab.getAttribute("data-market-tab");
        var buttons = els.market.querySelectorAll("[data-market-tab]");
        var panes = els.market.querySelectorAll("[data-market-pane]");
        for (var i = 0; i < buttons.length; i++) {
          if (buttons[i].getAttribute("data-market-tab") === name) {
            buttons[i].classList.add("is-on");
          } else {
            buttons[i].classList.remove("is-on");
          }
        }
        for (var p = 0; p < panes.length; p++) {
          if (panes[p].getAttribute("data-market-pane") === name) {
            panes[p].removeAttribute("hidden");
          } else {
            panes[p].setAttribute("hidden", "hidden");
          }
        }
      });
      var days = document.getElementById("hub-m-days");
      if (days) {
        days.addEventListener("change", refreshAudience);
      }
      var emailDays = document.getElementById("hub-e-days");
      if (emailDays) {
        emailDays.addEventListener("change", refreshAudience);
      }
      var mailForm = document.getElementById("hub-mail-form");
      if (mailForm) {
        mailForm.addEventListener("submit", function (event) {
          event.preventDefault();
          var send = document.getElementById("hub-e-send");
          var mailer = document.getElementById("hub-e-provider");
          var subject = document.getElementById("hub-e-subject");
          var text = document.getElementById("hub-e-text");
          var coupon = document.getElementById("hub-e-coupon");
          var amount = document.getElementById("hub-e-amount");
          var expire = document.getElementById("hub-e-expire");
          var windowDays = document.getElementById("hub-e-days");
          if (!mailer || !mailer.value) {
            toast("Önce bir mail kartını açın.", true);
            return;
          }
          if (send) {
            send.disabled = true;
          }
          api("/marketing/mail", {
            provider: mailer.value,
            days: windowDays ? windowDays.value : "30",
            subject: subject ? subject.value : "",
            message: text ? text.value : "",
            coupon_type: coupon ? coupon.value : "none",
            amount: amount ? amount.value : "0",
            expire_days: expire ? expire.value : "0",
          })
            .then(function (json) {
              toast(json.message || "Gönderildi");
            })
            .catch(function (err) {
              toast(err.message, true);
            })
            .then(function () {
              if (send) {
                send.disabled = false;
              }
            });
        });
      }
      var form = document.getElementById("hub-market-form");
      if (form) {
        form.addEventListener("submit", function (event) {
          event.preventDefault();
          var provider = document.getElementById("hub-m-provider");
          var text = document.getElementById("hub-m-text");
          var kind = document.getElementById("hub-m-kind");
          var send = document.getElementById("hub-m-send");
          if (!provider || !provider.value) {
            toast("Önce bir SMS kartını açın.", true);
            return;
          }
          if (send) {
            send.disabled = true;
          }
          api("/marketing/sms", {
            provider: provider.value,
            days: days ? days.value : "30",
            kind: kind ? kind.value : "ticari",
            message: text ? text.value : "",
          })
            .then(function (json) {
              toast(json.message || "Gönderildi");
            })
            .catch(function (err) {
              toast(err.message, true);
            })
            .then(function () {
              if (send) {
                send.disabled = false;
              }
            });
        });
      }
      refreshAudience();
    }

    function refreshAudience() {
      var days = document.getElementById("hub-m-days");
      var count = document.getElementById("hub-m-count");
      var provider = document.getElementById("hub-m-provider");
      var emailDays = document.getElementById("hub-e-days");
      var emailCount = document.getElementById("hub-e-count");
      if (!count && !emailCount) {
        return;
      }
      var windowDays = days ? days.value : "30";
      var mailDays = emailDays ? emailDays.value : windowDays;
      apiGet(
        "/marketing/sms?days=" +
          encodeURIComponent(windowDays) +
          "&email_days=" +
          encodeURIComponent(mailDays)
      )
        .then(function (json) {
          var list = toArray(json.providers);
          if (provider) {
            var current = provider.value;
            provider.innerHTML = list
              .map(function (row) {
                return '<option value="' + escapeHtml(row.id) + '">' + escapeHtml(row.name) + "</option>";
              })
              .join("");
            if (!list.length) {
              provider.innerHTML = '<option value="">Açık SMS kartı yok</option>';
            } else if (current) {
              provider.value = current;
            }
          }
          if (count) {
            count.textContent = (json.count || 0) + " benzersiz müşteri numarası.";
          }
          var mailer = document.getElementById("hub-e-provider");
          var mailers = toArray(json.mailers);
          if (mailer) {
            var currentMailer = mailer.value;
            mailer.innerHTML = mailers
              .map(function (row) {
                return '<option value="' + escapeHtml(row.id) + '">' + escapeHtml(row.name) + "</option>";
              })
              .join("");
            if (!mailers.length) {
              mailer.innerHTML = '<option value="">Açık mail kartı yok</option>';
            } else if (currentMailer) {
              mailer.value = currentMailer;
            }
          }
          if (emailCount) {
            var mailLine = (json.emails || 0) + " benzersiz e-posta.";
            if (!mailers.length) {
              mailLine += " Açık mail kartı yok.";
            }
            emailCount.textContent = mailLine;
          }
        })
        .catch(function (err) {
          if (count) {
            count.textContent = err.message;
          }
        });
    }

    function loadGib() {
      if (!els.gib) {
        return;
      }
      els.gib.innerHTML = '<div class="hub-empty">Taslaklar yükleniyor…</div>';
      apiGet("/gib")
        .then(function (json) {
          var items = toArray(json.items);
          if (!items.length) {
            els.gib.innerHTML = '<div class="hub-empty">İmzalanacak GİB taslağı yok. Canlı hesapta siparişten taslak açın.</div>';
            return;
          }
          var body = items
            .map(function (row) {
              return (
                "<tr><td>#" +
                escapeHtml(row.number) +
                "</td><td>" +
                escapeHtml(row.name) +
                "</td><td>" +
                escapeHtml(row.total) +
                '</td><td><input class="hub-input" type="text" inputmode="numeric" data-gib-code="' +
                escapeHtml(row.id) +
                '" placeholder="SMS kodu" /></td><td><button type="button" class="hub-btn" data-gib-sign="' +
                escapeHtml(row.id) +
                '">Kes</button> <button type="button" class="hub-btn" data-gib-sms="' +
                escapeHtml(row.id) +
                '">SMS</button></td></tr>'
              );
            })
            .join("");
          els.gib.innerHTML =
            '<table class="hub-table"><thead><tr><th>Sipariş</th><th>Müşteri</th><th>Tutar</th><th>Kod</th><th></th></tr></thead><tbody>' +
            body +
            "</tbody></table>";
        })
        .catch(function (err) {
          els.gib.innerHTML = '<div class="hub-empty">' + escapeHtml(err.message) + "</div>";
        });
    }

    function loadCatalog() {
      if (!els.catalog) {
        return;
      }
      if (catalogData) {
        paintCatalog();
        return;
      }
      els.catalog.innerHTML = '<div class="hub-empty">Katalog yükleniyor…</div>';
      apiGet("/catalog")
        .then(function (json) {
          catalogData = json;
          paintCatalog();
        })
        .catch(function (err) {
          els.catalog.innerHTML = '<div class="hub-empty">' + escapeHtml(err.message) + "</div>";
        });
    }

    function paintCatalog() {
      if (!catalogData || !els.catalog) {
        return;
      }
      var channels = toArray(catalogData.channels);
      var bar = channels
        .map(function (channel) {
          if (!channel.pull) {
            return '<p class="hub-muted">' + escapeHtml(channel.name) + ": " + escapeHtml(channel.note || "") + "</p>";
          }
          var off = channel.enabled ? "" : " disabled";
          return (
            '<button type="button" class="hub-btn" data-catalog-pull="' +
            escapeHtml(channel.id) +
            '"' +
            off +
            ">" +
            escapeHtml(channel.name) +
            " kategorilerini çek (" +
            (channel.count || 0) +
            ")</button>"
          );
        })
        .join("");
      var cats = toArray(catalogData.categories).filter(function (cat) {
        if (!query) {
          return true;
        }
        return String(cat.name || "").toLowerCase().indexOf(query) !== -1;
      });
      var pullable = channels.filter(function (channel) {
        return channel.pull;
      });
      var rows = cats
        .map(function (cat) {
          var maps = (catalogData.maps && catalogData.maps[String(cat.id)]) || {};
          var fields = pullable
            .map(function (channel) {
              var saved = maps[channel.id] || {};
              return (
                '<label class="hub-catalog__field"><span>' +
                escapeHtml(channel.name) +
                '</span><input class="hub-input" type="search" data-catalog-find="' +
                escapeHtml(channel.id) +
                '" data-term="' +
                escapeHtml(cat.id) +
                '" placeholder="En alt kategori ara" value="' +
                escapeHtml(saved.label || "") +
                '" /><span class="hub-catalog__hits" hidden></span></label>'
              );
            })
            .join("");
          return (
            '<article class="hub-catalog__row"><strong style="padding-left:' +
            (cat.depth || 0) * 16 +
            'px">' +
            escapeHtml(cat.name) +
            "</strong><div>" +
            fields +
            "</div></article>"
          );
        })
        .join("");
      if (!cats.length) {
        rows = '<div class="hub-empty">Kategori yok.</div>';
      }
      els.catalog.innerHTML = '<div class="hub-catalog__bar">' + bar + "</div>" + rows;
    }

    function pullCatalog(channel, page, button) {
      button.disabled = true;
      api("/catalog/pull", { channel: channel, page: page })
        .then(function (json) {
          if (!json.done) {
            return pullCatalog(channel, page + 1, button);
          }
          toArray(catalogData.channels).forEach(function (row) {
            if (row.id === channel) {
              row.count = json.total || 0;
            }
          });
          toast((json.total || 0) + " yaprak kategori alındı");
          paintCatalog();
        })
        .catch(function (err) {
          toast(err.message);
          button.disabled = false;
        });
    }

    function render() {
      var t = titles[view] || titles.overview;
      if (els.title) {
        els.title.textContent = t[0];
      }
      if (els.sub) {
        els.sub.textContent = t[1];
      }
      renderStats();
      renderGrid();
    }

    function fieldControl(field, value) {
      var val = value == null ? "" : String(value);
      if (field.type === "toggle") {
        var on = val === "yes";
        return (
          '<label class="hub-switch"><input type="checkbox" name="' +
          field.key +
          '" value="yes" ' +
          (on ? "checked" : "") +
          " /><span></span></label>"
        );
      }
      if (field.type === "select") {
        var opts = toArray(field.options)
          .map(function (o) {
            return (
              '<option value="' +
              escapeHtml(o.value) +
              '"' +
              (o.value === val ? " selected" : "") +
              ">" +
              escapeHtml(o.label) +
              "</option>"
            );
          })
          .join("");
        return '<select class="hub-input" name="' + field.key + '">' + opts + "</select>";
      }
      if (field.type === "textarea") {
        return '<textarea class="hub-input" name="' + field.key + '">' + escapeHtml(val) + "</textarea>";
      }
      if (field.type === "link") {
        return '<a class="button" href="' + escapeHtml(field.href || '') + '" target="_blank">' + escapeHtml(field.label || 'Aç') + ' &rarr;</a>';
      }
      var type = "text";
      if (field.type === "password" || field.secret) {
        type = "password";
      } else if (field.type === "number") {
        type = "number";
      } else if (field.type === "url") {
        type = "url";
      }
      var settings = current && current.settings ? current.settings : {};
      var ph = field.secret && settings[field.key + "_set"] ? "••••••••" : "";
      return (
        '<input class="hub-input" type="' +
        type +
        '" name="' +
        field.key +
        '" value="' +
        escapeHtml(val) +
        '" placeholder="' +
        ph +
        '" autocomplete="off" />'
      );
    }

    function escapeHtml(str) {
      return String(str)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");
    }

    function findItem(id) {
      var list = toArray(boot.integrations);
      for (var i = 0; i < list.length; i++) {
        if (String(list[i].id) === String(id)) {
          return list[i];
        }
      }
      return null;
    }

    function forceShowDrawer() {
      if (els.drawer.close && els.drawer.open) {
        try {
          els.drawer.close();
        } catch (err) {
          /* leftover modal state */
        }
      }
      els.drawer.removeAttribute("hidden");
      els.drawer.removeAttribute("open");
      els.drawer.classList.add("is-open");
      els.drawer.style.display = "block";
    }

    function openDrawer(id) {
      try {
        current = findItem(id);
        if (!current || !els.drawer) {
          return false;
        }

        if (els.drawerTitle) {
          els.drawerTitle.textContent = current.name;
        }
        if (els.drawerDesc) {
          els.drawerDesc.textContent = current.description;
        }
        if (els.drawerLogo) {
          els.drawerLogo.src = current.logoUrl || "";
        }

        var fields = toArray(current.fields);
        if (!els.form) {
          forceShowDrawer();
          return true;
        }

        if (current.status === "coming_soon" || !fields.length) {
          els.form.innerHTML =
            '<p class="hub-empty">Bu entegrasyon yakında eklenecek. Ayar alanı henüz yok.</p>';
        } else {
          var groups = {};
          for (var i = 0; i < fields.length; i++) {
            var field = fields[i];
            var g = field.group || "api";
            if (!groups[g]) {
              groups[g] = [];
            }
            groups[g].push(field);
          }
          var labels = boot.groups || {};
          var settings = current.settings || {};
          var html = "";
          for (var group in groups) {
            if (!Object.prototype.hasOwnProperty.call(groups, group)) {
              continue;
            }
            var groupHtml = "";
            var groupFields = groups[group];
            for (var f = 0; f < groupFields.length; f++) {
              groupHtml +=
                '<div class="hub-field"><label>' +
                escapeHtml(groupFields[f].label) +
                "</label>" +
                (groupFields[f].desc ? '<small class="hub-field-desc">' + escapeHtml(groupFields[f].desc) + '</small>' : '') +
                fieldControl(groupFields[f], settings[groupFields[f].key]) +
                "</div>";
            }
            html +=
              '<section class="hub-group"><h3>' +
              escapeHtml(labels[group] || group) +
              "</h3>" +
              groupHtml +
              "</section>";
          }
          els.form.innerHTML = html;
        }

        if (els.testBtn) {
          els.testBtn.textContent =
            current.id === "smtp" ? "SMTP test gönder" : "Bağlantıyı dene";
        }

        closeGuide();
        forceShowDrawer();
        return true;
      } catch (err) {
        window.alert("Ayarlar açılamadı: " + (err && err.message ? err.message : err));
        return false;
      }
    }

    function listHtml(items, ordered) {
      var rows = toArray(items)
        .map(function (line) {
          return "<li>" + escapeHtml(line) + "</li>";
        })
        .join("");
      if (!rows) {
        return "<p class=\"hub-empty\">Bilgi yok.</p>";
      }
      return ordered ? "<ol>" + rows + "</ol>" : "<ul>" + rows + "</ul>";
    }

    function showGuide() {
      if (!els.guide) {
        return;
      }
      els.guide.removeAttribute("hidden");
      els.guide.classList.add("is-open");
      els.guide.style.display = "block";
    }

    function openGuide(id) {
      var item = findItem(id);
      if (!item || !els.guide) {
        return false;
      }
      closeDrawer();
      if (els.guideTitle) {
        els.guideTitle.textContent = item.name;
      }
      if (els.guideDesc) {
        els.guideDesc.textContent = "Kullanım ve bilgiler";
      }
      if (els.guideLogo) {
        els.guideLogo.src = item.logoUrl || "";
      }
      var guide = item.guide || {};
      if (els.guideBody) {
        els.guideBody.innerHTML =
          '<section class="hub-group"><h3>Neler yapılabilir</h3>' +
          listHtml(guide.can, false) +
          '</section><section class="hub-group"><h3>Kullanım</h3>' +
          listHtml(guide.steps, true) +
          "</section>";
      }
      showGuide();
      return true;
    }

    function closeGuide() {
      if (!els.guide) {
        return;
      }
      els.guide.classList.remove("is-open");
      els.guide.style.display = "none";
    }

    function closeDrawer() {
      if (!els.drawer) {
        return;
      }
      if (typeof els.drawer.close === "function" && els.drawer.open) {
        try {
          els.drawer.close();
        } catch (err) {
          /* ignore */
        }
      }
      els.drawer.classList.remove("is-open");
      els.drawer.removeAttribute("open");
      els.drawer.style.display = "none";
      current = null;
    }

    function toast(message) {
      if (!els.toast) {
        window.alert(message);
        return;
      }
      els.toast.hidden = false;
      els.toast.classList.add("is-open");
      els.toast.textContent = message;
      window.setTimeout(function () {
        els.toast.hidden = true;
        els.toast.classList.remove("is-open");
      }, 2800);
    }

    function apiGet(path) {
      return fetch(boot.restUrl + path, {
        method: "GET",
        credentials: "same-origin",
        headers: { "X-WP-Nonce": boot.nonce },
      }).then(function (res) {
        return res.json().catch(function () {
          return {};
        }).then(function (json) {
          if (!res.ok) {
            throw new Error(json.message || "İşlem başarısız");
          }
          return json;
        });
      });
    }

    function api(path, body) {
      return fetch(boot.restUrl + path, {
        method: "POST",
        credentials: "same-origin",
        headers: {
          "Content-Type": "application/json",
          "X-WP-Nonce": boot.nonce,
        },
        body: JSON.stringify(body || {}),
      }).then(function (res) {
        return res
          .json()
          .catch(function () {
            return {};
          })
          .then(function (json) {
            if (!res.ok) {
              throw new Error(json.message || "İşlem başarısız");
            }
            return json;
          });
      });
    }

    function replaceItem(item) {
      boot.integrations = toArray(boot.integrations).map(function (row) {
        return row.id === item.id ? item : row;
      });
    }

    window.hubOpenSettings = openDrawer;
    window.hubCloseSettings = closeDrawer;
    window.hubOpenGuide = openGuide;
    window.hubCloseGuide = closeGuide;

    var navItems = document.querySelectorAll(".hub-nav__item");
    for (var n = 0; n < navItems.length; n++) {
      (function (btn) {
        btn.addEventListener("click", function () {
          var next = btn.getAttribute("data-view") || "overview";
          var params = new URLSearchParams(window.location.search);
          var page = params.get("page") || "";
          if (page && page !== "hub-entegrasyon") {
            window.location.href = "admin.php?page=hub-entegrasyon&view=" + encodeURIComponent(next);
            return;
          }
          for (var i = 0; i < navItems.length; i++) {
            navItems[i].classList.remove("is-active");
          }
          btn.classList.add("is-active");
          view = next;
          render();
        });
      })(navItems[n]);
    }

    if (els.search) {
      els.search.addEventListener("input", function () {
        query = els.search.value.trim().toLowerCase();
        renderGrid();
      });
    }

    if (els.gib) {
      els.gib.addEventListener("click", function (event) {
        var btn = event.target;
        if (!btn || !btn.getAttribute) {
          return;
        }
        var signId = btn.getAttribute("data-gib-sign");
        var smsId = btn.getAttribute("data-gib-sms");
        if (signId) {
          var input = els.gib.querySelector('[data-gib-code="' + signId + '"]');
          var code = input ? input.value.trim() : "";
          api("/gib/sign", { order: signId, code: code })
            .then(function (json) {
              toast(json.message || "Fatura kesildi.");
              loadGib();
            })
            .catch(function (err) {
              toast(err.message);
            });
        }
        if (smsId) {
          api("/gib/sms", { order: smsId })
            .then(function (json) {
              toast(json.message || "SMS gitti.");
            })
            .catch(function (err) {
              toast(err.message);
            });
        }
      });
    }

    if (els.catalog) {
      els.catalog.addEventListener("input", function (event) {
        var input = event.target;
        if (!input || !input.getAttribute || !input.getAttribute("data-catalog-find")) {
          return;
        }
        window.clearTimeout(catalogTimer);
        catalogTimer = window.setTimeout(function () {
          var q = input.value.trim();
          var box = input.parentNode;
          var list = box ? box.querySelector(".hub-catalog__hits") : null;
          if (!list || q.length < 2) {
            if (list) {
              list.hidden = true;
            }
            if (q.length === 0 && catalogData) {
              var termId = String(input.getAttribute("data-term"));
              var channelId = input.getAttribute("data-catalog-find");
              if (catalogData.maps && catalogData.maps[termId]) {
                delete catalogData.maps[termId][channelId];
              }
              api("/catalog/map", { term: termId, channel: channelId, remote: "" }).catch(function () {});
            }
            return;
          }
          apiGet("/catalog/search?channel=" + encodeURIComponent(input.getAttribute("data-catalog-find")) + "&q=" + encodeURIComponent(q))
            .then(function (json) {
              var items = toArray(json.items);
              if (!items.length) {
                list.hidden = true;
                return;
              }
              list.hidden = false;
              list.innerHTML = items
                .map(function (item) {
                  return (
                    '<button type="button" data-catalog-pick="' +
                    escapeHtml(item.id) +
                    '" data-channel="' +
                    escapeHtml(input.getAttribute("data-catalog-find")) +
                    '" data-term="' +
                    escapeHtml(input.getAttribute("data-term")) +
                    '">' +
                    escapeHtml(item.path) +
                    "</button>"
                  );
                })
                .join("");
            })
            .catch(function () {
              list.hidden = true;
            });
        }, 280);
      });
    }

    function onDocClick(event) {
      var target = event.target;
      if (!target) {
        return;
      }
      if (typeof target.closest !== "function") {
        return;
      }

      var pullBtn = target.closest("[data-catalog-pull]");
      if (pullBtn && catalogData) {
        event.preventDefault();
        pullCatalog(pullBtn.getAttribute("data-catalog-pull"), 0, pullBtn);
        return;
      }
      var hit = target.closest("[data-catalog-pick]");
      if (hit) {
        event.preventDefault();
        var box = hit.closest(".hub-catalog__field");
        var input = box ? box.querySelector("input") : null;
        api("/catalog/map", {
          term: hit.getAttribute("data-term"),
          channel: hit.getAttribute("data-channel"),
          remote: hit.getAttribute("data-catalog-pick"),
        })
          .then(function (json) {
            var term = String(hit.getAttribute("data-term"));
            var channel = hit.getAttribute("data-channel");
            if (!catalogData.maps) {
              catalogData.maps = {};
            }
            if (!catalogData.maps[term]) {
              catalogData.maps[term] = {};
            }
            catalogData.maps[term][channel] = { id: hit.getAttribute("data-catalog-pick"), label: json.label || "" };
            if (input) {
              input.value = json.label || "";
            }
            if (box) {
              var list = box.querySelector(".hub-catalog__hits");
              if (list) {
                list.hidden = true;
              }
            }
            toast("Eşleştirme kaydedildi");
          })
          .catch(function (err) {
            toast(err.message);
          });
        return;
      }
      var channelBtn = target.closest("[data-desk-channel]");
      if (channelBtn) {
        event.preventDefault();
        deskChannel = channelBtn.getAttribute("data-desk-channel") || "all";
        paintDesk();
        return;
      }

      var billBtn = target.closest("[data-bill]");
      if (billBtn) {
        event.preventDefault();
        var row = billBtn.closest("tr");
        var select = row ? row.querySelector("select") : null;
        var provider = select ? select.value : "";
        billBtn.disabled = true;
        api("/marketplace-orders/" + billBtn.getAttribute("data-bill") + "/invoice", { provider: provider })
          .then(function (json) {
            toast(json.message || "Fatura oluşturuldu");
            loadDesk();
          })
          .catch(function (err) {
            billBtn.disabled = false;
            toast(err.message);
          });
        return;
      }

      var closeEl = target.closest("[data-close]");
      if (closeEl && els.drawer && els.drawer.contains(closeEl)) {
        event.preventDefault();
        closeDrawer();
        return;
      }
      if (closeEl && els.guide && els.guide.contains(closeEl)) {
        event.preventDefault();
        closeGuide();
        return;
      }

      var guideBtn = target.closest("[data-guide]");
      if (guideBtn) {
        event.preventDefault();
        event.stopPropagation();
        openGuide(guideBtn.getAttribute("data-guide"));
        return;
      }

      var openBtn = target.closest("[data-open]");
      if (openBtn) {
        event.preventDefault();
        event.stopPropagation();
        openDrawer(openBtn.getAttribute("data-open"));
        return;
      }

    }

    var toggleBusy = {};

    function onToggleChange(event) {
      var toggle = event.target;
      if (!toggle || !toggle.getAttribute || !toggle.getAttribute("data-toggle")) {
        return;
      }
      if (toggle.disabled) {
        return;
      }
      var id = toggle.getAttribute("data-toggle");
      if (toggleBusy[id]) {
        return;
      }
      var enabled = !!toggle.checked;
      toggleBusy[id] = true;
      api("/integrations/" + id + "/toggle", {
        enabled: enabled,
      })
        .then(function (json) {
          if (json.item) {
            replaceItem(json.item);
            toggle.checked = !!json.item.enabled;
          }
          boot.stats = json.stats;
          toast(json.item && json.item.enabled ? "Entegrasyon açıldı" : "Entegrasyon kapatıldı");
          render();
        })
        .catch(function (err) {
          toggle.checked = !enabled;
          toast(err.message);
        })
        .then(function () {
          toggleBusy[id] = false;
        });
    }

    document.addEventListener("click", onDocClick);
    els.grid.addEventListener("click", function (event) {
      var tab = event.target;
      if (!tab || !tab.getAttribute || !tab.getAttribute("data-msg-tab")) {
        return;
      }
      messageTab = tab.getAttribute("data-msg-tab") || "sms";
      renderGrid();
    });
    els.grid.addEventListener("change", onToggleChange);

    if (els.form) {
      els.form.addEventListener("submit", function (event) {
        event.preventDefault();
        if (!current) {
          return;
        }
        var data = {};
        var form = new FormData(els.form);
        var fields = toArray(current.fields);
        for (var i = 0; i < fields.length; i++) {
          var field = fields[i];
          if (field.type === "toggle") {
            data[field.key] = form.get(field.key) ? "yes" : "no";
          } else if (form.has(field.key)) {
            data[field.key] = form.get(field.key);
          }
        }
        data.enabled = current.enabled ? "yes" : "no";
        api("/integrations/" + current.id + "/settings", data)
          .then(function (json) {
            replaceItem(json.item);
            toast(json.message || "Kaydedildi");
            closeDrawer();
            render();
          })
          .catch(function (err) {
            toast(err.message);
          });
      });
    }

    if (els.testBtn) {
      els.testBtn.addEventListener("click", function () {
        if (!current) {
          return;
        }
        els.testBtn.disabled = true;
        var body = {};
        if (current.id === "smtp" && els.form) {
          var te = els.form.querySelector('[name="test_email"]');
          if (te && te.value) {
            body.test_email = String(te.value).trim();
          }
        }
        api("/integrations/" + current.id + "/test", body)
          .then(function (json) {
            toast(json.message || "Bağlantı başarılı");
          })
          .catch(function (err) {
            toast(err.message);
          })
          .then(function () {
            els.testBtn.disabled = false;
          });
      });
    }

    var startView = els.app ? els.app.getAttribute("data-start") : "";
    if (startView && titles[startView]) {
      view = startView;
      for (var s = 0; s < navItems.length; s++) {
        if (navItems[s].getAttribute("data-view") === startView) {
          navItems[s].classList.add("is-active");
        } else {
          navItems[s].classList.remove("is-active");
        }
      }
    }

    render();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
