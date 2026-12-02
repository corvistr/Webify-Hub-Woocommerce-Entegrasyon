<?php
/**
 * Akbank 3D Pay Hosting auto-submit.
 *
 * @package Hub_Entegrasyon
 *
 * @var string $url Hosting URL.
 * @var array  $fields Form fields.
 * @var string $logo Logo.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="hub-ak" style="max-width:440px;margin:24px auto;padding:22px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;font-family:Inter,system-ui,sans-serif;text-align:center">
	<img src="<?php echo esc_url( $logo ); ?>" alt="Akbank" width="48" height="48" style="border-radius:10px;object-fit:cover" />
	<p style="margin:14px 0 6px;font-size:15px;font-weight:650;color:#0f172a"><?php esc_html_e( 'Akbank güvenli ödeme', 'hub-entegrasyon' ); ?></p>
	<p style="margin:0 0 12px;font-size:13px;color:#64748b"><?php esc_html_e( 'Kart bilgileri banka sayfasında alınır. Yönlendiriliyorsunuz…', 'hub-entegrasyon' ); ?></p>
	<form id="hub-ak-form" method="post" action="<?php echo esc_url( $url ); ?>">
		<?php foreach ( $fields as $name => $value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
		<?php endforeach; ?>
		<button type="submit" style="width:100%;height:44px;border:0;border-radius:12px;background:#C4161C;color:#fff;font-weight:650;cursor:pointer">
			<?php esc_html_e( 'Devam et', 'hub-entegrasyon' ); ?>
		</button>
	</form>
</div>
<script>document.getElementById("hub-ak-form").submit();</script>
