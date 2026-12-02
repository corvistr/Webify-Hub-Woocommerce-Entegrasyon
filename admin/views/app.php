<?php
/**
 * Admin app shell.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="hub-app" id="hub-app" data-start="<?php echo esc_attr( isset( $hub_view ) ? $hub_view : 'overview' ); ?>">
	<aside class="hub-sidebar">
		<div class="hub-brand">
			<span class="hub-brand__mark" aria-hidden="true">
				<svg viewBox="0 0 32 32" width="28" height="28"><rect width="32" height="32" rx="8" fill="#6366f1"/><path d="M8 18V10h6.2c3.2 0 5.2 1.7 5.2 4.1 0 2.4-2 4.1-5.2 4.1H8zm0 8v-6h7.4L22 26h-5.2l-4.2-6H11V26H8z" fill="#fff"/></svg>
			</span>
			<div>
				<strong>Entegrasyon Merkezi</strong>
				<span>WooCommerce Hub</span>
			</div>
		</div>
		<nav class="hub-nav" aria-label="<?php esc_attr_e( 'Bölümler', 'hub-entegrasyon' ); ?>">
			<?php $hub_nav = isset( $hub_view ) ? $hub_view : 'overview'; ?>
			<button type="button" class="hub-nav__item<?php echo 'overview' === $hub_nav ? ' is-active' : ''; ?>" data-view="overview"><?php esc_html_e( 'Genel bakış', 'hub-entegrasyon' ); ?></button>
			<button type="button" class="hub-nav__item<?php echo 'payment' === $hub_nav ? ' is-active' : ''; ?>" data-view="payment"><?php esc_html_e( 'Ödeme', 'hub-entegrasyon' ); ?></button>
			<button type="button" class="hub-nav__item<?php echo 'shipping' === $hub_nav ? ' is-active' : ''; ?>" data-view="shipping"><?php esc_html_e( 'Kargo', 'hub-entegrasyon' ); ?></button>
			<button type="button" class="hub-nav__item<?php echo 'invoice' === $hub_nav ? ' is-active' : ''; ?>" data-view="invoice"><?php esc_html_e( 'Fatura', 'hub-entegrasyon' ); ?></button>
			<button type="button" class="hub-nav__item<?php echo 'marketplace' === $hub_nav ? ' is-active' : ''; ?>" data-view="marketplace"><?php esc_html_e( 'Pazaryeri', 'hub-entegrasyon' ); ?></button>
			<button type="button" class="hub-nav__item<?php echo 'sms' === $hub_nav ? ' is-active' : ''; ?>" data-view="sms"><?php esc_html_e( 'Mesajlar', 'hub-entegrasyon' ); ?></button>
			<button type="button" class="hub-nav__item<?php echo 'special' === $hub_nav ? ' is-active' : ''; ?>" data-view="special"><?php esc_html_e( 'Özel', 'hub-entegrasyon' ); ?></button>
			<button type="button" class="hub-nav__item<?php echo 'logs' === $hub_nav ? ' is-active' : ''; ?>" data-view="logs"><?php esc_html_e( 'Kayıtlar', 'hub-entegrasyon' ); ?></button>
			<button type="button" class="hub-nav__item<?php echo 'changelog' === $hub_nav ? ' is-active' : ''; ?>" data-view="changelog"><?php esc_html_e( 'Changelog', 'hub-entegrasyon' ); ?></button>
		</nav>
		<div class="hub-sidebar__foot">
			<span class="hub-pill">v<?php echo esc_html( HUB_VERSION ); ?></span>
			<a href="https://webify.com.tr" target="_blank" rel="noopener noreferrer">Webify</a>
		</div>
	</aside>

	<main class="hub-main">
		<header class="hub-topbar">
			<div>
				<h1 id="hub-page-title"><?php esc_html_e( 'Genel bakış', 'hub-entegrasyon' ); ?></h1>
				<p id="hub-page-sub"><?php esc_html_e( 'Tüm ödeme, kargo, fatura ve mesaj bağlantıları tek panelde.', 'hub-entegrasyon' ); ?></p>
			</div>
			<div class="hub-topbar__actions">
				<label class="hub-search">
					<span class="screen-reader-text"><?php esc_html_e( 'Ara', 'hub-entegrasyon' ); ?></span>
					<input type="search" id="hub-search" placeholder="<?php esc_attr_e( 'Entegrasyon ara…', 'hub-entegrasyon' ); ?>" />
				</label>
			</div>
		</header>

		<section class="hub-stats" id="hub-stats"></section>
		<section class="hub-desk is-hidden" id="hub-desk">
			<div class="hub-desk__bar">
				<div class="hub-desk__filters" id="hub-desk-filters"></div>
			</div>
			<div id="hub-desk-table"></div>
		</section>
		<section class="hub-grid" id="hub-grid"></section>
		<section class="hub-catalog is-hidden" id="hub-catalog"></section>
		<section class="hub-gib is-hidden" id="hub-gib"></section>
		<section class="hub-market is-hidden" id="hub-market"></section>
		<section class="hub-forms-panel is-hidden" id="hub-forms-panel"></section>
		<section class="hub-logs is-hidden" id="hub-logs"></section>
		<section class="hub-changelog is-hidden" id="hub-changelog"></section>
	</main>

</div>

<style id="hub-drawer-critical">
#hub-drawer,#hub-guide{display:none;position:fixed;inset:0;z-index:2147483646;width:100%;height:100%;margin:0;padding:0;border:0;background:transparent}
#hub-drawer.is-open,#hub-guide.is-open{display:block!important}
#hub-drawer .hub-drawer__panel,#hub-guide .hub-drawer__panel{position:absolute;top:0;right:0;height:100%;width:min(520px,100%);background:#fff;box-shadow:-20px 0 60px rgb(15 23 42 / .18);display:flex;flex-direction:column}
#hub-toast.hub-toast{position:fixed;right:24px;bottom:24px;z-index:2147483647}
#hub-toast.hub-toast.is-open{display:block!important}
</style>
<div class="hub-drawer" id="hub-drawer">
		<div class="hub-drawer__backdrop" data-close="1"></div>
		<aside class="hub-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="hub-drawer-title">
			<header class="hub-drawer__head">
				<div class="hub-drawer__ident">
					<img id="hub-drawer-logo" class="hub-logo" alt="" width="48" height="48" />
					<div>
						<h2 id="hub-drawer-title"></h2>
						<p id="hub-drawer-desc"></p>
					</div>
				</div>
				<button type="button" class="hub-icon-btn" data-close="1" aria-label="<?php esc_attr_e( 'Kapat', 'hub-entegrasyon' ); ?>">×</button>
			</header>
			<form id="hub-settings-form" class="hub-drawer__body"></form>
			<footer class="hub-drawer__foot">
				<button type="button" class="hub-btn hub-btn--ghost" id="hub-test-btn"><?php esc_html_e( 'Bağlantıyı dene', 'hub-entegrasyon' ); ?></button>
				<button type="submit" form="hub-settings-form" class="hub-btn hub-btn--primary" id="hub-save-btn"><?php esc_html_e( 'Kaydet', 'hub-entegrasyon' ); ?></button>
			</footer>
		</aside>
</div>
<div class="hub-drawer" id="hub-guide">
		<div class="hub-drawer__backdrop" data-close="1"></div>
		<aside class="hub-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="hub-guide-title">
			<header class="hub-drawer__head">
				<div class="hub-drawer__ident">
					<img id="hub-guide-logo" class="hub-logo" alt="" width="48" height="48" />
					<div>
						<h2 id="hub-guide-title"></h2>
						<p id="hub-guide-desc"></p>
					</div>
				</div>
				<button type="button" class="hub-icon-btn" data-close="1" aria-label="<?php esc_attr_e( 'Kapat', 'hub-entegrasyon' ); ?>">×</button>
			</header>
			<div id="hub-guide-body" class="hub-drawer__body"></div>
			<footer class="hub-drawer__foot">
				<button type="button" class="hub-btn" data-close="1"><?php esc_html_e( 'Kapat', 'hub-entegrasyon' ); ?></button>
			</footer>
		</aside>
</div>

	<div class="hub-toast" id="hub-toast" hidden></div>

<script>
window.hubEntegrasyon = <?php echo wp_json_encode( Hub_Entegrasyon::bootstrap_data(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
window.hubOpenSettings = window.hubOpenSettings || function (id) {
  var drawer = document.getElementById("hub-drawer");
  if (!drawer) { return; }
  drawer.classList.add("is-open");
  drawer.style.display = "block";
};
window.hubOpenGuide = window.hubOpenGuide || function (id) {
  var guide = document.getElementById("hub-guide");
  if (!guide) { return; }
  guide.classList.add("is-open");
  guide.style.display = "block";
};
</script>
<script src="<?php echo esc_url( HUB_URL . 'admin/js/admin.js?ver=' . rawurlencode( HUB_VERSION ) ); ?>"></script>
