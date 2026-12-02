<?php
/**
 * Bank hosted NestPay form.
 *
 * @package Hub_Entegrasyon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form id="hub-nestpay" method="post" action="<?php echo esc_url( $form['action'] ); ?>">
	<?php foreach ( $form['fields'] as $name => $value ) : ?>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
	<?php endforeach; ?>
	<p><?php esc_html_e( 'Banka ödeme sayfasına yönlendiriliyorsunuz.', 'hub-entegrasyon' ); ?></p>
	<button type="submit"><?php esc_html_e( 'Devam et', 'hub-entegrasyon' ); ?></button>
</form>
<script>document.getElementById('hub-nestpay').submit();</script>
