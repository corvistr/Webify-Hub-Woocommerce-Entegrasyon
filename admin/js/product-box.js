(function ($) {
	function pane(channel) {
		$(".hub-offer__tab").removeClass("is-on");
		$('.hub-offer__tab[data-hub-tab="' + channel + '"]').addClass("is-on");
		$(".hub-offer__pane").removeClass("is-on");
		$('.hub-offer__pane[data-hub-pane="' + channel + '"]').addClass("is-on");
	}

	$(document).on("click", ".hub-offer__tab", function () {
		pane($(this).data("hub-tab"));
	});

	$(document).on("click", ".hub-brand-find", function () {
		var $field = $(this).closest(".hub-offer__field");
		var query = $field.find(".hub-brand-q").val();
		$field.find(".hub-brand-hint").text("");
		$.post(hubProductBox.ajax, {
			action: "hub_brand_search",
			nonce: hubProductBox.nonce,
			channel: $(this).data("channel"),
			q: query
		}).done(function (res) {
			if (!res || !res.success || !res.data.brands.length) {
				$field.find(".hub-brand-hint").text(res && res.data && res.data.message ? res.data.message : "Marka bulunamadı.");
				return;
			}
			var first = res.data.brands[0];
			$field.find(".hub-brand-id").val(first.id);
			$field.find(".hub-brand-hint").text(first.name + " · " + first.id);
		}).fail(function () {
			$field.find(".hub-brand-hint").text("Marka aranamadı.");
		});
	});

	$(document).on("click", ".hub-attr-refresh", function () {
		var $button = $(this);
		$button.prop("disabled", true);
		$.post(hubProductBox.ajax, {
			action: "hub_attr_refresh",
			nonce: hubProductBox.nonce,
			channel: $button.data("channel"),
			remote: $button.data("remote")
		}).done(function () {
			window.location.reload();
		}).fail(function () {
			$button.prop("disabled", false);
		});
	});
})(jQuery);
