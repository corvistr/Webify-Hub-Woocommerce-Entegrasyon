/**
 * Webify Forms builder — WPForms-like UI + field widths.
 */
(function () {
  "use strict";

  var cfg = window.hubFormsBuilder || {};
  var forms = Array.isArray(cfg.forms) ? cfg.forms.slice() : [];
  var types = cfg.fieldTypes || {};
  var i18n = cfg.i18n || {};

  var STANDARD = ["text", "textarea", "select", "radio", "checkbox", "number", "email"];
  var FANCY = ["tel", "url", "date", "hidden"];

  function esc(s) {
    return String(s == null ? "" : s)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function uid(prefix) {
    return (prefix || "f_") + Math.random().toString(36).slice(2, 9);
  }

  function findForm(id) {
    for (var i = 0; i < forms.length; i++) {
      if (forms[i].id === id) return forms[i];
    }
    return null;
  }

  function post(action, data) {
    var fd = new FormData();
    fd.append("action", action);
    fd.append("_nonce", cfg.nonce || "");
    Object.keys(data || {}).forEach(function (k) {
      fd.append(k, data[k]);
    });
    return fetch(cfg.ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" }).then(function (r) {
      return r.json();
    });
  }

  function blankForm(title) {
    var name = String(title || "").trim();
    return {
      id: uid("f_"),
      title: name,
      fields: [
        { id: "first", type: "text", label: "Ad", required: true, placeholder: "Ad", options: [], default: "", hint: "", width: "50" },
        { id: "last", type: "text", label: "Soyad", required: true, placeholder: "Soyad", options: [], default: "", hint: "", width: "50" },
        { id: "email", type: "email", label: "E-posta", required: true, placeholder: "", options: [], default: "", hint: "", width: "100" },
        { id: "message", type: "textarea", label: "Mesaj", required: true, placeholder: "", options: [], default: "", hint: "", width: "100" },
      ],
      settings: {
        submit_label: "Gönder",
        success_message: "Teşekkürler! Mesajınız alındı.",
        email_to: "",
        email_subject: name ? name + " — yeni gönderim" : "Yeni form gönderimi",
        show_title: "yes",
        store_entries: "yes",
        use_captcha: "no",
      },
    };
  }

  function normalizeWorking(f) {
    if (!f) f = blankForm();
    f.fields = (f.fields || []).map(function (field) {
      return {
        id: field.id || uid("fld_"),
        type: field.type || "text",
        label: field.label || "",
        placeholder: field.placeholder || "",
        required: !!field.required,
        options: Array.isArray(field.options) ? field.options.slice() : [],
        default: field.default || "",
        hint: field.hint || "",
        width: field.width === "33" || field.width === "50" ? field.width : "100",
      };
    });
    f.settings = f.settings || {};
    return f;
  }

  /* ——— List ——— */
  function renderList() {
    var root = document.getElementById("hub-forms-list-root");
    if (!root) return;
    if (!forms.length) {
      root.innerHTML = '<div class="hub-forms-empty">Henüz form yok. Yeni form oluşturun.</div>';
      return;
    }
    var rows = forms
      .map(function (f) {
        var sc = '[hub_form id="' + f.id + '"]';
        return (
          "<tr><td><strong>" +
          esc(f.title) +
          '</strong><div class="hub-forms-muted">' +
          esc(f.id) +
          "</div></td><td><code class=\"hub-forms-code\">" +
          esc(sc) +
          "</code></td><td>" +
          (f.fields ? f.fields.length : 0) +
          ' alan</td><td style="white-space:nowrap">' +
          '<a class="button button-small" href="admin.php?page=hub-forms&view=edit&form_id=' +
          encodeURIComponent(f.id) +
          '">Düzenle</a> ' +
          '<a class="button button-small" href="admin.php?page=hub-forms&view=entries&form_id=' +
          encodeURIComponent(f.id) +
          '">Gönderimler</a> ' +
          '<button type="button" class="button button-small hub-forms-del" data-id="' +
          esc(f.id) +
          '">Sil</button></td></tr>'
        );
      })
      .join("");
    root.innerHTML =
      '<table class="hub-forms-list"><thead><tr><th>Form</th><th>Shortcode</th><th>Alanlar</th><th></th></tr></thead><tbody>' +
      rows +
      "</tbody></table>";
    root.querySelectorAll(".hub-forms-del").forEach(function (btn) {
      btn.addEventListener("click", function () {
        if (!window.confirm(i18n.confirm || "Silmek istiyor musunuz?")) return;
        var id = btn.getAttribute("data-id");
        post("hub_forms_delete", { id: id }).then(function (res) {
          if (!res.success) return;
          forms = forms.filter(function (f) {
            return f.id !== id;
          });
          renderList();
        });
      });
    });
  }

  /* ——— Builder state ——— */
  var state = null;
  var ui = { nav: "fields", fieldsTab: "add", selected: null };

  function icon(name) {
    var paths = {
      setup: '<path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9c.3.6.9 1 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z"/>',
      fields: '<path d="M4 6h16M4 12h16M4 18h10"/>',
      settings: '<path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M18.4 5.6l-2.1 2.1M7.7 16.3l-2.1 2.1"/><circle cx="12" cy="12" r="3"/>',
    };
    return (
      '<svg class="hub-fb__nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' +
      (paths[name] || paths.fields) +
      "</svg>"
    );
  }

  function paint() {
    var root = document.getElementById("hub-forms-builder");
    if (!root || !state) return;

    var sc = document.getElementById("hub-forms-shortcode");
    if (sc) sc.textContent = '[hub_form id="' + state.id + '"]';

    root.innerHTML =
      '<nav class="hub-fb__nav" id="hub-fb-nav">' +
      '<button type="button" data-nav="setup"' +
      (ui.nav === "setup" ? ' class="is-active"' : "") +
      ">" +
      icon("setup") +
      "Kurulum</button>" +
      '<button type="button" data-nav="fields"' +
      (ui.nav === "fields" ? ' class="is-active"' : "") +
      ">" +
      icon("fields") +
      "Alanlar</button>" +
      '<button type="button" data-nav="settings"' +
      (ui.nav === "settings" ? ' class="is-active"' : "") +
      ">" +
      icon("settings") +
      "Ayarlar</button>" +
      "</nav>" +
      '<aside class="hub-fb__side" id="hub-fb-side"></aside>' +
      '<main class="hub-fb__canvas" id="hub-fb-canvas"></main>';

    paintSide();
    paintCanvas();

    root.querySelectorAll("#hub-fb-nav [data-nav]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        ui.nav = btn.getAttribute("data-nav");
        if (ui.nav === "fields") ui.fieldsTab = "add";
        paint();
      });
    });
  }

  function paintSide() {
    var side = document.getElementById("hub-fb-side");
    if (!side) return;

    if (ui.nav === "setup") {
      side.innerHTML =
        '<div class="hub-fb__side-body hub-fb__setup">' +
        '<div class="hub-fb__opt"><label>Form adı</label><input type="text" id="hf-title" value="' +
        esc(state.title) +
        '"></div>' +
        '<div class="hub-fb__opt"><label>Shortcode</label><code class="hub-forms-code">[hub_form id="' +
        esc(state.id) +
        '"]</code><p class="hub-fb__hint">Sayfa veya yazıya yapıştırın.</p></div>' +
        "</div>";
      bindInput("hf-title", function (v) {
        state.title = v;
        var t = document.querySelector(".hub-fb__paper-title");
        if (t) t.textContent = v || "Form";
      });
      return;
    }

    if (ui.nav === "settings") {
      side.innerHTML =
        '<div class="hub-fb__side-body hub-fb__settings">' +
        '<div class="hub-fb__opt"><label>Bildirim e-posta</label><input type="email" id="hf-email" value="' +
        esc(state.settings.email_to || "") +
        '" placeholder="Boşsa admin e-posta"></div>' +
        '<div class="hub-fb__opt"><label>E-posta konusu</label><input type="text" id="hf-subject" value="' +
        esc(state.settings.email_subject || "") +
        '"></div>' +
        '<div class="hub-fb__opt"><label>Gönder butonu</label><input type="text" id="hf-submit" value="' +
        esc(state.settings.submit_label || "") +
        '"></div>' +
        '<div class="hub-fb__opt"><label>Başarı mesajı</label><input type="text" id="hf-success" value="' +
        esc(state.settings.success_message || "") +
        '"></div>' +
        '<div class="hub-fb__opt"><label class="hub-fb__check"><input type="checkbox" id="hf-show-title"' +
        (state.settings.show_title !== "no" ? " checked" : "") +
        "> Başlığı göster</label></div>" +
        '<div class="hub-fb__opt"><label class="hub-fb__check"><input type="checkbox" id="hf-store"' +
        (state.settings.store_entries !== "no" ? " checked" : "") +
        "> Gönderimleri kaydet</label></div>" +
        '<div class="hub-fb__opt"><label class="hub-fb__check"><input type="checkbox" id="hf-captcha"' +
        (state.settings.use_captcha === "yes" ? " checked" : "") +
        "> Captcha kullan</label></div>" +
        "</div>";
      bindInput("hf-email", function (v) {
        state.settings.email_to = v;
      });
      bindInput("hf-subject", function (v) {
        state.settings.email_subject = v;
      });
      bindInput("hf-submit", function (v) {
        state.settings.submit_label = v;
        paintCanvas();
      });
      bindInput("hf-success", function (v) {
        state.settings.success_message = v;
      });
      bindCheck("hf-show-title", function (on) {
        state.settings.show_title = on ? "yes" : "no";
        paintCanvas();
      });
      bindCheck("hf-store", function (on) {
        state.settings.store_entries = on ? "yes" : "no";
      });
      bindCheck("hf-captcha", function (on) {
        state.settings.use_captcha = on ? "yes" : "no";
      });
      return;
    }

    // Fields nav
    side.innerHTML =
      '<div class="hub-fb__tabs">' +
      '<button type="button" data-ftab="add"' +
      (ui.fieldsTab === "add" ? ' class="is-active"' : "") +
      ">Alan ekle</button>" +
      '<button type="button" data-ftab="options"' +
      (ui.fieldsTab === "options" ? ' class="is-active"' : "") +
      ">Alan seçenekleri</button>" +
      "</div>" +
      '<div class="hub-fb__side-body" id="hub-fb-fields-body"></div>';

    side.querySelectorAll("[data-ftab]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        ui.fieldsTab = btn.getAttribute("data-ftab");
        paint();
      });
    });

    var body = document.getElementById("hub-fb-fields-body");
    if (ui.fieldsTab === "add") {
      body.innerHTML =
        paletteGroup("Standart alanlar", STANDARD) + paletteGroup("Gelişmiş alanlar", FANCY);
      body.querySelectorAll("[data-add]").forEach(function (btn) {
        btn.addEventListener("click", function () {
          addField(btn.getAttribute("data-add"));
        });
      });
    } else {
      paintFieldOptions(body);
    }
  }

  function paletteGroup(title, keys) {
    var btns = keys
      .map(function (k) {
        return (
          '<button type="button" class="hub-fb__palette-btn" data-add="' +
          k +
          '">' +
          esc(types[k] || k) +
          "</button>"
        );
      })
      .join("");
    return (
      '<div class="hub-fb__group"><h3 class="hub-fb__group-title">' +
      esc(title) +
      '</h3><div class="hub-fb__palette">' +
      btns +
      "</div></div>"
    );
  }

  function paintFieldOptions(body) {
    var idx = state.fields.findIndex(function (f) {
      return f.id === ui.selected;
    });
    if (idx < 0) {
      body.innerHTML =
        '<div class="hub-fb__empty-opt">Sağdaki önizlemeden bir alan seçin.<br>Genişlik, etiket ve zorunluluk burada ayarlanır.</div>';
      return;
    }
    var field = state.fields[idx];
    var needs = field.type === "select" || field.type === "radio";
    body.innerHTML =
      '<div class="hub-fb__opt"><label>Etiket</label><input type="text" id="fo-label" value="' +
      esc(field.label) +
      '"></div>' +
      '<div class="hub-fb__opt"><label>Tip</label><select id="fo-type">' +
      Object.keys(types)
        .map(function (k) {
          return '<option value="' + k + '"' + (k === field.type ? " selected" : "") + ">" + esc(types[k]) + "</option>";
        })
        .join("") +
      "</select></div>" +
      '<div class="hub-fb__opt"><label>Genişlik</label><div class="hub-fb__widths">' +
      widthBtn("100", field.width) +
      widthBtn("50", field.width) +
      widthBtn("33", field.width) +
      '</div><p class="hub-fb__hint">%50 + %50 yan yana; %33 üçlü sıra.</p></div>' +
      '<div class="hub-fb__opt"><label>Placeholder</label><input type="text" id="fo-ph" value="' +
      esc(field.placeholder) +
      '"></div>' +
      (needs
        ? '<div class="hub-fb__opt"><label>Seçenekler (satır başına)</label><textarea id="fo-opts" rows="4">' +
          esc((field.options || []).join("\n")) +
          "</textarea></div>"
        : "") +
      '<div class="hub-fb__opt"><label class="hub-fb__check"><input type="checkbox" id="fo-req"' +
      (field.required ? " checked" : "") +
      "> Zorunlu alan</label></div>" +
      '<div class="hub-fb__opt"><label>İpucu</label><input type="text" id="fo-hint" value="' +
      esc(field.hint || "") +
      '"></div>';

    bindInput("fo-label", function (v) {
      field.label = v;
      paintCanvas();
    });
    bindInput("fo-ph", function (v) {
      field.placeholder = v;
      paintCanvas();
    });
    bindInput("fo-hint", function (v) {
      field.hint = v;
    });
    var typeEl = document.getElementById("fo-type");
    if (typeEl) {
      typeEl.addEventListener("change", function () {
        field.type = typeEl.value;
        paint();
      });
    }
    bindCheck("fo-req", function (on) {
      field.required = on;
      paintCanvas();
    });
    var opts = document.getElementById("fo-opts");
    if (opts) {
      opts.addEventListener("input", function () {
        field.options = String(opts.value)
          .split(/\r?\n/)
          .map(function (x) {
            return x.trim();
          })
          .filter(Boolean);
        paintCanvas();
      });
    }
    body.querySelectorAll("[data-width]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        field.width = btn.getAttribute("data-width");
        paint();
      });
    });
  }

  function widthBtn(w, cur) {
    return (
      '<button type="button" data-width="' +
      w +
      '"' +
      (String(cur) === w ? ' class="is-active"' : "") +
      ">%" +
      w +
      "</button>"
    );
  }

  function bindInput(id, cb) {
    var n = document.getElementById(id);
    if (!n) return;
    n.addEventListener("input", function () {
      cb(n.value);
    });
  }

  function bindCheck(id, cb) {
    var n = document.getElementById(id);
    if (!n) return;
    n.addEventListener("change", function () {
      cb(!!n.checked);
    });
  }

  function addField(type) {
    var field = {
      id: uid("fld_"),
      type: type,
      label: types[type] || type,
      placeholder: "",
      required: false,
      options: type === "select" || type === "radio" ? ["Seçenek 1", "Seçenek 2"] : [],
      default: "",
      hint: "",
      width: "100",
    };
    state.fields.push(field);
    ui.selected = field.id;
    ui.fieldsTab = "options";
    paint();
  }

  function paintCanvas() {
    var canvas = document.getElementById("hub-fb-canvas");
    if (!canvas) return;
    var title =
      state.settings.show_title !== "no"
        ? '<h2 class="hub-fb__paper-title">' + esc(state.title || "Form") + "</h2>"
        : "";
    var fieldsHtml = state.fields
      .filter(function (f) {
        return f.type !== "hidden";
      })
      .map(function (f) {
        return previewField(f);
      })
      .join("");
    canvas.innerHTML =
      '<div class="hub-fb__paper">' +
      title +
      '<div class="hub-fb__grid">' +
      fieldsHtml +
      "</div>" +
      '<div class="hub-fb__submit-preview">' +
      esc(state.settings.submit_label || "Gönder") +
      "</div></div>";

    canvas.querySelectorAll(".hub-fb__field").forEach(function (node) {
      node.addEventListener("click", function (e) {
        if (e.target.closest("[data-act]")) return;
        ui.selected = node.getAttribute("data-id");
        ui.nav = "fields";
        ui.fieldsTab = "options";
        paint();
      });
      node.querySelectorAll("[data-act]").forEach(function (btn) {
        btn.addEventListener("click", function (e) {
          e.stopPropagation();
          var id = node.getAttribute("data-id");
          var act = btn.getAttribute("data-act");
          var i = state.fields.findIndex(function (f) {
            return f.id === id;
          });
          if (i < 0) return;
          if (act === "del") {
            state.fields.splice(i, 1);
            if (ui.selected === id) ui.selected = null;
          } else if (act === "up" && i > 0) {
            var a = state.fields[i - 1];
            state.fields[i - 1] = state.fields[i];
            state.fields[i] = a;
          } else if (act === "down" && i < state.fields.length - 1) {
            var b = state.fields[i + 1];
            state.fields[i + 1] = state.fields[i];
            state.fields[i] = b;
          }
          paint();
        });
      });
    });
  }

  function previewField(f) {
    var w = f.width === "33" || f.width === "50" ? f.width : "100";
    var ctrl = '<div class="hub-fb__field-ctrl">' + esc(f.placeholder || "") + "</div>";
    if (f.type === "textarea") ctrl = '<div class="hub-fb__field-ctrl hub-fb__field-ctrl--area"></div>';
    if (f.type === "select")
      ctrl =
        '<div class="hub-fb__field-ctrl">▼ ' +
        esc((f.options && f.options[0]) || "Seçin…") +
        "</div>";
    if (f.type === "checkbox")
      ctrl = '<div class="hub-fb__field-ctrl">☐ ' + esc(f.label) + "</div>";
    if (f.type === "radio")
      ctrl =
        '<div class="hub-fb__field-ctrl">' +
        (f.options || [])
          .slice(0, 3)
          .map(function (o) {
            return "○ " + esc(o);
          })
          .join(" &nbsp; ") +
        "</div>";

    var label =
      f.type === "checkbox"
        ? ""
        : '<span class="hub-fb__field-label">' +
          esc(f.label) +
          (f.required ? ' <span class="hub-fb__field-req">*</span>' : "") +
          "</span>";

    return (
      '<div class="hub-fb__field hub-fb__field--w' +
      w +
      (ui.selected === f.id ? " is-selected" : "") +
      '" data-id="' +
      esc(f.id) +
      '">' +
      '<div class="hub-fb__field-tools">' +
      '<button type="button" data-act="up" title="Yukarı">↑</button>' +
      '<button type="button" data-act="down" title="Aşağı">↓</button>' +
      '<button type="button" data-act="del" title="Sil">×</button>' +
      "</div>" +
      label +
      ctrl +
      "</div>"
    );
  }

  function wireSave() {
    var saveBtn = document.getElementById("hub-forms-save");
    if (!saveBtn) return;
    saveBtn.onclick = function () {
      var status = document.getElementById("hub-forms-status");
      if (!String(state.title || "").trim()) {
        if (status) status.textContent = i18n.nameNeed || "Form adı zorunlu.";
        ui.nav = "setup";
        paint();
        var titleInput = document.getElementById("hf-title");
        if (titleInput) titleInput.focus();
        return;
      }
      if (status) status.textContent = "…";
      post("hub_forms_save", { form: JSON.stringify(state) }).then(function (res) {
        if (!res.success) {
          if (status) status.textContent = (res.data && res.data) || "Hata";
          return;
        }
        var saved = res.data.form;
        var idx = forms.findIndex(function (f) {
          return f.id === saved.id;
        });
        if (idx >= 0) forms[idx] = saved;
        else forms.push(saved);
        state.id = saved.id;
        if (status) status.textContent = i18n.saved || "Kaydedildi.";
        var sc = document.getElementById("hub-forms-shortcode");
        if (sc) sc.textContent = '[hub_form id="' + saved.id + '"]';
        if (window.history && window.history.replaceState) {
          window.history.replaceState({}, "", "admin.php?page=hub-forms&view=edit&form_id=" + encodeURIComponent(saved.id));
        }
        setTimeout(function () {
          if (status) status.textContent = "";
        }, 2500);
      });
    };
  }

  function bootNewFormModal() {
    var openBtn = document.getElementById("hub-forms-new");
    var modal = document.getElementById("hub-forms-name-modal");
    var input = document.getElementById("hub-forms-new-title");
    var err = document.getElementById("hub-forms-new-err");
    var go = document.getElementById("hub-forms-new-go");
    var cancel = document.getElementById("hub-forms-new-cancel");
    if (!openBtn || !modal || !input) return;

    function close() {
      modal.hidden = true;
      if (err) {
        err.hidden = true;
        err.textContent = "";
      }
      input.value = "";
    }

    function submit() {
      var name = String(input.value || "").trim();
      if (!name) {
        if (err) {
          err.hidden = false;
          err.textContent = i18n.nameNeed || "Form adı zorunlu.";
        }
        input.focus();
        return;
      }
      window.location.href =
        "admin.php?page=hub-forms&view=edit&new_title=" + encodeURIComponent(name);
    }

    openBtn.addEventListener("click", function () {
      modal.hidden = false;
      setTimeout(function () {
        input.focus();
      }, 30);
    });
    if (cancel) cancel.addEventListener("click", close);
    if (go) go.addEventListener("click", submit);
    input.addEventListener("keydown", function (e) {
      if (e.key === "Enter") {
        e.preventDefault();
        submit();
      }
      if (e.key === "Escape") close();
    });
    modal.addEventListener("click", function (e) {
      if (e.target === modal) close();
    });
  }

  function bootBuilder() {
    var root = document.getElementById("hub-forms-builder");
    if (!root) return;
    var id = root.getAttribute("data-form-id") || "";
    var newTitle = root.getAttribute("data-new-title") || "";
    var existing = id ? findForm(id) : null;

    if (existing) {
      state = normalizeWorking(existing);
    } else if (String(newTitle).trim()) {
      state = normalizeWorking(blankForm(newTitle));
      ui.nav = "fields";
    } else {
      // İsimsiz yeni form engeli: listeye dön / ad iste.
      window.location.href = "admin.php?page=hub-forms&need_name=1";
      return;
    }

    if (state.fields.length) ui.selected = state.fields[0].id;
    paint();
    wireSave();
  }

  function bootEntries() {
    document.querySelectorAll(".hub-forms-del-entry").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var id = btn.getAttribute("data-id");
        post("hub_forms_delete_entry", { id: id }).then(function (res) {
          if (res.success) {
            var tr = btn.closest("tr");
            if (tr) tr.remove();
          }
        });
      });
    });
  }

  function boot() {
    renderList();
    bootNewFormModal();
    bootBuilder();
    bootEntries();
    if (/[?&]need_name=1/.test(window.location.search)) {
      var btn = document.getElementById("hub-forms-new");
      if (btn) btn.click();
    }
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", boot);
  else boot();
})();
