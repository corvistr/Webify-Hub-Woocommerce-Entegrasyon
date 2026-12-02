<?php
/**
 * ZiraatPay Direct POST 3D form — hosting panel.
 *
 * Kart ZiraatPay’e gider; sitede PAN tutulmaz.
 *
 * @package Hub_Entegrasyon
 *
 * @var WC_Order $order Order.
 * @var string   $action Sale3d URL.
 * @var string   $logo Logo URL.
 * @var bool     $inst_on Installments enabled.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="hub-zp">
	<div class="hub-zp__card">
		<header class="hub-zp__head">
			<img src="<?php echo esc_url( $logo ); ?>" alt="ZiraatPay" width="40" height="40" />
			<span><?php esc_html_e( 'Güvenli ödeme', 'hub-entegrasyon' ); ?></span>
		</header>
		<p class="hub-zp__meta">
			<?php echo esc_html( sprintf( __( 'Sipariş #%1$s — %2$s %3$s', 'hub-entegrasyon' ), $order->get_order_number(), $order->get_total(), $order->get_currency() ) ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( $action ); ?>" id="hub-zp-form" class="hub-zp__form" novalidate autocomplete="off">
			<label class="hub-zp__field">
				<span><?php esc_html_e( 'Kart sahibi', 'hub-entegrasyon' ); ?></span>
				<input type="text" name="cardOwner" id="hub-zp-holder" maxlength="32" autocomplete="cc-name" placeholder="<?php esc_attr_e( 'Ad Soyad', 'hub-entegrasyon' ); ?>" required />
			</label>

			<label class="hub-zp__field">
				<span><?php esc_html_e( 'Kart numarası', 'hub-entegrasyon' ); ?></span>
				<input type="text" name="pan" id="hub-zp-number" inputmode="numeric" maxlength="19" autocomplete="cc-number" placeholder="•••• •••• •••• ••••" required />
			</label>

			<div class="hub-zp__row">
				<label class="hub-zp__field">
					<span><?php esc_html_e( 'Son kullanma', 'hub-entegrasyon' ); ?></span>
					<input type="text" id="hub-zp-exp" inputmode="numeric" maxlength="5" autocomplete="cc-exp" placeholder="AA/YY" required />
					<input type="hidden" name="expiryMonth" id="hub-zp-month" />
					<input type="hidden" name="expiryYear" id="hub-zp-year" />
				</label>
				<label class="hub-zp__field">
					<span>CVV</span>
					<input type="password" name="cvv" id="hub-zp-cvv" inputmode="numeric" maxlength="4" autocomplete="cc-csc" placeholder="•••" required />
				</label>
			</div>

			<?php if ( $inst_on ) : ?>
			<fieldset class="hub-zp__inst" id="hub-zp-inst">
				<legend><?php esc_html_e( 'Taksit', 'hub-entegrasyon' ); ?></legend>
				<div id="hub-zp-inst-list">
					<label class="hub-zp__radio">
						<input type="radio" name="installmentCount" value="1" checked />
						<span><?php esc_html_e( 'Tek çekim', 'hub-entegrasyon' ); ?></span>
					</label>
				</div>
			</fieldset>
			<?php else : ?>
			<input type="hidden" name="installmentCount" value="1" />
			<?php endif; ?>

			<input type="hidden" name="points" value="" />
			<input type="hidden" name="paymentSystem" value="" />

			<p class="hub-zp__err" id="hub-zp-err" hidden></p>
			<button type="submit" class="hub-zp__btn" id="hub-zp-submit"><?php esc_html_e( 'Öde', 'hub-entegrasyon' ); ?></button>
		</form>
	</div>
</div>
