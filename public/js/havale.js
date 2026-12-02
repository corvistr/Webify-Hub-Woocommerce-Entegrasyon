(function () {
  function paint() {
    if (!window.hubHavale || !hubHavale.label) {
      return;
    }
    var label = document.querySelector('label[for="payment_method_bacs"]');
    if (!label) {
      var radio = document.querySelector('input[name="payment_method"][value="bacs"]');
      if (radio && radio.id) {
        label = document.querySelector('label[for="' + radio.id + '"]');
      }
    }
    if (!label || label.textContent.indexOf(hubHavale.label) !== -1) {
      return;
    }
    var mark = document.createElement("span");
    mark.className = "hub-havale-rate";
    mark.textContent = " — " + hubHavale.label;
    label.appendChild(mark);
  }
  paint();
  if (window.jQuery) {
    jQuery(document.body).on("updated_checkout", paint);
  }

  if (!window.wp || !wp.data || typeof wp.data.subscribe !== "function") {
    return;
  }
  var last = null;
  var token = 0;
  wp.data.subscribe(function () {
    var store = wp.data.select("wc/store/payment");
    if (!store || typeof store.getActivePaymentMethod !== "function") {
      return;
    }
    var method = store.getActivePaymentMethod() || "";
    if (!method || method === last) {
      return;
    }
    last = method;
    var current = ++token;
    var attempt = 0;
    function push() {
      if (current !== token) {
        return;
      }
      var api = window.wc && wc.blocksCheckout;
      if (!api || typeof api.extensionCartUpdate !== "function") {
        if (attempt < 25) {
          attempt += 1;
          window.setTimeout(push, 200);
        }
        return;
      }
      api.extensionCartUpdate({
        namespace: "hub-havale",
        data: { payment_method: method },
      });
    }
    window.setTimeout(push, 80);
  });
})();
