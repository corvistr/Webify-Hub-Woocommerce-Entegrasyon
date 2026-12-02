<?php
/**
 * Kuveyt Türk receipt form — hosting panel.
 *
 * @package Hub_Entegrasyon
 *
 * @var WC_Order $order Order.
 * @var array    $rates Installment table.
 * @var bool     $has_rates Has rates.
 */

defined( 'ABSPATH' ) || exit;
$logo = Hub_Assets::logo_url( 'kuveytturk', 'kuveytturk.jpg' );
?>
<div class="hub-kt">
	<div class="hub-kt__card">
		<header class="hub-kt__head">
			<img src="<?php echo esc_url( $logo ); ?>" alt="Kuveyt Türk" width="140" height="24" />
			<span><?php esc_html_e( 'Güvenli ödeme', 'hub-entegrasyon' ); ?></span>
		</header>
		<p class="hub-kt__meta">
			<?php echo esc_html( sprintf( __( 'Sipariş #%1$s — %2$s %3$s', 'hub-entegrasyon' ), $order->get_order_number(), $order->get_total(), $order->get_currency() ) ); ?>
		</p>
		<form method="post" id="hub-kt-form" class="hub-kt__form" novalidate>
			<input type="hidden" name="order-id" value="<?php echo esc_attr( $order->get_id() ); ?>" />
			<input type="hidden" name="hub_kt_pay" value="1" />
			<?php wp_nonce_field( 'hub_kt_pay_' . $order->get_id(), 'hub_kt_nonce' ); ?>

			<label class="hub-kt__field">
				<span><?php esc_html_e( 'Kart sahibi', 'hub-entegrasyon' ); ?></span>
				<input type="text" name="card-holder" id="hub-kt-holder" maxlength="45" autocomplete="cc-name" placeholder="<?php esc_attr_e( 'Ad Soyad', 'hub-entegrasyon' ); ?>" required />
			</label>

			<label class="hub-kt__field">
				<span><?php esc_html_e( 'Kart numarası', 'hub-entegrasyon' ); ?></span>
				<input type="text" name="card-number" id="hub-kt-number" inputmode="numeric" maxlength="19" autocomplete="cc-number" placeholder="•••• •••• •••• ••••" required />
			</label>

			<div class="hub-kt__row">
				<label class="hub-kt__field">
					<span><?php esc_html_e( 'Son kullanma', 'hub-entegrasyon' ); ?></span>
					<input type="text" name="card-expire-date" id="hub-kt-exp" inputmode="numeric" maxlength="5" autocomplete="cc-exp" placeholder="AA/YY" required />
				</label>
				<label class="hub-kt__field">
					<span>CVV</span>
					<input type="password" name="card-cvv" id="hub-kt-cvv" inputmode="numeric" maxlength="4" autocomplete="cc-csc" placeholder="•••" required />
				</label>
			</div>

			<?php if ( $has_rates ) : ?>
			<fieldset class="hub-kt__inst" id="hub-kt-inst" hidden>
				<legend><?php esc_html_e( 'Taksit (yalnızca banka kartı)', 'hub-entegrasyon' ); ?></legend>
				<?php foreach ( $rates as $n => $row ) : ?>
					<?php if ( empty( $row['active'] ) ) { continue; } ?>
					<label class="hub-kt__radio">
						<input type="radio" name="installment" value="<?php echo esc_attr( $n ); ?>" <?php checked( 1, $n ); ?> />
						<span><?php echo esc_html( sprintf( _n( '%d taksit', '%d taksit', $n, 'hub-entegrasyon' ), $n ) ); ?></span>
						<strong><?php echo esc_html( $row['total'] . ' / ' . $row['monthly'] ); ?></strong>
					</label>
				<?php endforeach; ?>
			</fieldset>
			<?php endif; ?>

			<p class="hub-kt__err" id="hub-kt-err" hidden></p>
			<button type="submit" class="hub-kt__btn" id="hub-kt-submit"><?php esc_html_e( 'Öde', 'hub-entegrasyon' ); ?></button>
		</form>
	</div>
</div>
