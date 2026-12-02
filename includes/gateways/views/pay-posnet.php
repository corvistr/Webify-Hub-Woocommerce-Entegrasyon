<?php
/**
 * Yapı Kredi Posnet redirect form.
 *
 * @package Hub_Entegrasyon
 *
 * @var string               $action Form action.
 * @var array<string,string> $fields Fields.
 * @var string               $logo Logo.
 * @var string               $title Title.
 * @var string               $brand Brand.
 */

defined( 'ABSPATH' ) || exit;
?>
<div style="max-width:440px;margin:24px auto;padding:22px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;font-family:Inter,system-ui,sans-serif;text-align:center">
	<?php if ( $logo ) : ?>
		<img src="<?php echo esc_url( $logo ); ?>" alt="" width="48" height="48" style="border-radius:10px;object-fit:cover" />
	<?php endif; ?>
	<p style="margin:14px 0 6px;font-size:15px;font-weight:650;color:#0f172a"><?php echo esc_html( $title ); ?></p>
	<p style="margin:0 0 12px;font-size:13px;color:#64748b"><?php esc_html_e( 'Kart bilgileri Yapı Kredi sayfasında alınır. Yönlendiriliyorsunuz…', 'hub-entegrasyon' ); ?></p>
	<form name="hub_posnet" method="post" action="<?php echo esc_url( $action ); ?>">
		<?php foreach ( $fields as $name => $value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
		<?php endforeach; ?>
		<button type="submit" style="width:100%;height:44px;border:0;border-radius:12px;background:<?php echo esc_attr( $brand ); ?>;color:#fff;font-weight:650"><?php esc_html_e( 'Devam et', 'hub-entegrasyon' ); ?></button>
	</form>
</div>
<script>document.forms.hub_posnet.submit();</script>
