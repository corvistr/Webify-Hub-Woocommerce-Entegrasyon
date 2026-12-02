<?php
/**
 * PayTR iframe.
 *
 * @package Hub_Entegrasyon
 *
 * @var string $url Iframe URL.
 * @var string $logo Logo.
 * @var string $title Title.
 */

defined( 'ABSPATH' ) || exit;
?>
<div style="max-width:640px;margin:24px auto;padding:22px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;font-family:Inter,system-ui,sans-serif">
	<div style="text-align:center">
		<?php if ( $logo ) : ?>
			<img src="<?php echo esc_url( $logo ); ?>" alt="" width="48" height="48" style="border-radius:10px;object-fit:cover" />
		<?php endif; ?>
		<p style="margin:14px 0 6px;font-size:15px;font-weight:650;color:#0f172a"><?php echo esc_html( $title ); ?></p>
		<p style="margin:0 0 16px;font-size:13px;color:#64748b"><?php esc_html_e( 'Kart bilgileri PayTR sayfasında alınır.', 'hub-entegrasyon' ); ?></p>
	</div>
	<iframe src="<?php echo esc_url( $url ); ?>" id="hub-paytr-frame" title="PayTR" style="width:100%;min-height:640px;border:0"></iframe>
</div>
<script src="https://www.paytr.com/js/iframeResizer.min.js"></script>
<script>if(window.iFrameResize){iFrameResize({},'#hub-paytr-frame');}</script>
