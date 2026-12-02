<?php
/**
 * iyzico redirect.
 *
 * @package Hub_Entegrasyon
 *
 * @var string $url URL.
 * @var string $logo Logo.
 * @var string $title Title.
 * @var string $brand Brand.
 */

defined( 'ABSPATH' ) || exit;
?>
<div style="max-width:440px;margin:24px auto;padding:22px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;font-family:Inter,system-ui,sans-serif;text-align:center">
	<?php if ( $logo ) : ?>
		<img src="<?php echo esc_url( $logo ); ?>" alt="" width="48" height="48" style="border-radius:10px;object-fit:cover" />
	<?php endif; ?>
	<p style="margin:14px 0 6px;font-size:15px;font-weight:650;color:#0f172a"><?php echo esc_html( $title ); ?></p>
	<p style="margin:0 0 12px;font-size:13px;color:#64748b"><?php esc_html_e( 'Kart bilgileri iyzico sayfasında alınır. Yönlendiriliyorsunuz…', 'hub-entegrasyon' ); ?></p>
	<a href="<?php echo esc_url( $url ); ?>" style="display:inline-block;width:100%;height:44px;line-height:44px;border-radius:12px;background:<?php echo esc_attr( $brand ); ?>;color:#fff;font-weight:650;text-decoration:none"><?php esc_html_e( 'Devam et', 'hub-entegrasyon' ); ?></a>
</div>
<script>window.location.href=<?php echo wp_json_encode( $url ); ?>;</script>
