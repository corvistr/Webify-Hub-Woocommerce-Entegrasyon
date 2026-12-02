(function () {
  var places = window.hubCicekciPlaces && hubCicekciPlaces.places ? hubCicekciPlaces.places : {};
  var il = document.getElementById("hub-cicek-il");
  var ilce = document.getElementById("hub-cicek-ilce");
  var chips = document.getElementById("hub-cicek-chips");
  var areasInput = document.getElementById("hub-cicek-areas");
  var slotsInput = document.getElementById("hub-cicek-slots");
  if (!il || !ilce || !chips || !areasInput || !slotsInput) {
    return;
  }

  il.addEventListener("change", function () {
    var list = places[il.value] || [];
    var html = "";
    for (var i = 0; i < list.length; i++) {
      html += '<option value="' + escapeAttr(list[i]) + '">' + escapeText(list[i]) + "</option>";
    }
    ilce.innerHTML = html;
  });

  document.getElementById("hub-cicek-add").addEventListener("click", function () {
    addSelected(false);
  });
  document.getElementById("hub-cicek-all").addEventListener("click", function () {
    addSelected(true);
  });
  chips.addEventListener("click", function (event) {
    var node = event.target;
    if (!node.className || String(node.className).indexOf("hub-cicek-drop") === -1) {
      return;
    }
    var li = node.parentNode;
    if (li && li.parentNode) {
      li.parentNode.removeChild(li);
    }
  });

  var form = document.getElementById("post");
  if (form) {
    form.addEventListener("submit", sync);
  }

  function addSelected(all) {
    if (!il.value) {
      return;
    }
    var names = [];
    if (all) {
      names = places[il.value] || [];
    } else {
      for (var i = 0; i < ilce.options.length; i++) {
        if (ilce.options[i].selected) {
          names.push(ilce.options[i].value);
        }
      }
    }
    for (var n = 0; n < names.length; n++) {
      if (hasChip(il.value, names[n])) {
        continue;
      }
      var li = document.createElement("li");
      li.setAttribute("data-il", il.value);
      li.setAttribute("data-ilce", names[n]);
      li.innerHTML = "<span>" + escapeText(names[n] + "/" + il.value) + '</span> <button type="button" class="button-link hub-cicek-drop">Kaldır</button>';
      chips.appendChild(li);
    }
  }

  function hasChip(province, district) {
    var items = chips.querySelectorAll("li");
    for (var i = 0; i < items.length; i++) {
      if (items[i].getAttribute("data-il") === province && items[i].getAttribute("data-ilce") === district) {
        return true;
      }
    }
    return false;
  }

  function sync() {
    var areas = [];
    var items = chips.querySelectorAll("li");
    var i;
    for (i = 0; i < items.length; i++) {
      areas.push({
        il: items[i].getAttribute("data-il"),
        ilce: items[i].getAttribute("data-ilce"),
      });
    }
    areasInput.value = JSON.stringify(areas);
    var chosen = document.querySelectorAll(".hub-cicek-hour-input");
    var list = [];
    for (i = 0; i < chosen.length; i++) {
      if (!chosen[i].checked) {
        continue;
      }
      var parts = String(chosen[i].value).split("-");
      if (parts.length === 2) {
        list.push([parts[0], parts[1]]);
      }
    }
    var days = document.querySelectorAll(".hub-cicek-day-input");
    var slots = {};
    if (list.length) {
      for (i = 0; i < days.length; i++) {
        if (days[i].checked) {
          slots[days[i].value] = list;
        }
      }
    }
    slotsInput.value = JSON.stringify(slots);
  }

  function escapeText(value) {
    return String(value)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;");
  }

  function escapeAttr(value) {
    return escapeText(value).replace(/"/g, "&quot;");
  }
})();
