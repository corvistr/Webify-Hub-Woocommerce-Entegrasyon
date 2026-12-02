<?php
/**
 * PayTR Direkt API — card posts to PayTR, not WordPress.
 *
 * @package Hub_Entegrasyon
 *
 * @var string $url PayTR odeme URL.
 * @var array  $fields Hidden fields.
 * @var string $logo Logo.
 * @var string $title Title.
 */

defined( 'ABSPATH' ) || exit;
?>
<div style="max-width:440px;margin:24px auto;padding:22px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;font-family:Inter,system-ui,sans-serif">
	<div style="text-align:center">
		<?php if ( $logo ) : ?>
			<img src="<?php echo esc_url( $logo ); ?>" alt="" width="48" height="48" style="border-radius:10px;object-fit:cover" />
		<?php endif; ?>
		<p style="margin:14px 0 6px;font-size:15px;font-weight:650;color:#0f172a"><?php echo esc_html( $title ); ?></p>
		<p style="margin:0 0 16px;font-size:13px;color:#64748b"><?php esc_html_e( 'Kart bilgisi doğrudan PayTR’ye gider.', 'hub-entegrasyon' ); ?></p>
	</div>
	<form id="hub-paytr-direct" method="post" action="<?php echo esc_url( $url ); ?>" autocomplete="off">
		<?php foreach ( $fields as $name => $value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" />
		<?php endforeach; ?>
		<label style="display:block;margin:0 0 10px;font-size:12px;color:#64748b">
			<?php esc_html_e( 'Kart sahibi', 'hub-entegrasyon' ); ?>
			<input name="cc_owner" required maxlength="50" autocomplete="cc-name" style="display:block;width:100%;margin-top:4px;height:40px;padding:0 12px;border:1px solid #e2e8f0;border-radius:10px;color:#0f172a" />
		</label>
		<label style="display:block;margin:0 0 10px;font-size:12px;color:#64748b">
			<?php esc_html_e( 'Kart numarası', 'hub-entegrasyon' ); ?>
			<input id="hub-paytr-pan" name="card_number" required inputmode="numeric" maxlength="19" autocomplete="cc-number" style="display:block;width:100%;margin-top:4px;height:40px;padding:0 12px;border:1px solid #e2e8f0;border-radius:10px;color:#0f172a" />
		</label>
		<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-bottom:14px">
			<label style="font-size:12px;color:#64748b">
				<?php esc_html_e( 'Ay', 'hub-entegrasyon' ); ?>
				<input name="expiry_month" required inputmode="numeric" maxlength="2" autocomplete="cc-exp-month" placeholder="AA" style="display:block;width:100%;margin-top:4px;height:40px;padding:0 12px;border:1px solid #e2e8f0;border-radius:10px;color:#0f172a" />
			</label>
			<label style="font-size:12px;color:#64748b">
				<?php esc_html_e( 'Yıl', 'hub-entegrasyon' ); ?>
				<input name="expiry_year" required inputmode="numeric" maxlength="2" autocomplete="cc-exp-year" placeholder="YY" style="display:block;width:100%;margin-top:4px;height:40px;padding:0 12px;border:1px solid #e2e8f0;border-radius:10px;color:#0f172a" />
			</label>
			<label style="font-size:12px;color:#64748b">
				CVV
				<input name="cvv" required inputmode="numeric" maxlength="4" autocomplete="cc-csc" style="display:block;width:100%;margin-top:4px;height:40px;padding:0 12px;border:1px solid #e2e8f0;border-radius:10px;color:#0f172a" />
			</label>
		</div>
		<button type="submit" style="width:100%;height:44px;border:0;border-radius:12px;background:#1A9AD6;color:#fff;font-weight:650;cursor:pointer"><?php esc_html_e( 'Öde', 'hub-entegrasyon' ); ?></button>
	</form>
</div>
<script>
document.getElementById('hub-paytr-direct').addEventListener('submit', function () {
	var pan = document.getElementById('hub-paytr-pan');
	pan.value = pan.value.replace(/\D/g, '');
});
</script>
