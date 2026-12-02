<?php
/**
 * Redirect to the Moka hosted payment page.
 *
 * @package Hub_Entegrasyon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'Moka ödeme sayfasına yönlendiriliyorsunuz.', 'hub-entegrasyon' ); ?></p>
<p><a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Devam et', 'hub-entegrasyon' ); ?></a></p>
<script>window.location.href = <?php echo wp_json_encode( $url ); ?>;</script>
