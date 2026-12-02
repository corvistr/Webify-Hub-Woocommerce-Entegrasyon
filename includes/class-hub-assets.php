<?php
/**
 * Logo and asset helpers.
 *
 * Source files are 512×512; UI CSS scales them down.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Assets
 */
class Hub_Assets {

	/**
	 * Public URL for an integration logo (PNG/WebP/JPG preferred).
	 *
	 * @param string $id Integration id.
	 * @param string $declared Registry filename fallback.
	 * @return string
	 */
	public static function logo_url( $id, $declared = '' ) {
		$found = self::find_logo( $id, $declared );
		if ( $found ) {
			return trailingslashit( HUB_URL . $found['dir'] ) . rawurlencode( $found['file'] );
		}
		$fallback = $declared ? $declared : $id . '.svg';
		return HUB_URL . 'admin/assets/logos/' . rawurlencode( $fallback );
	}

	/**
	 * Filename inside the logos directory.
	 *
	 * @param string $id Integration id.
	 * @param string $declared Fallback filename.
	 * @return string
	 */
	public static function logo_file( $id, $declared = '' ) {
		$found = self::find_logo( $id, $declared );
		return $found ? $found['file'] : ( $declared ? $declared : $id . '.svg' );
	}

	/**
	 * Locate a raster logo first, then SVG.
	 *
	 * @param string $id Integration id.
	 * @param string $declared Fallback filename.
	 * @return array{dir:string,file:string}|null
	 */
	protected static function find_logo( $id, $declared ) {
		$needles = self::aliases( $id );
		if ( $declared ) {
			$needles[] = strtolower( pathinfo( $declared, PATHINFO_FILENAME ) );
		}

		$raster = array( 'png', 'webp', 'jpg', 'jpeg' );
		$all    = array_merge( $raster, array( 'svg' ) );

		foreach ( self::dirs() as $rel => $abs ) {
			if ( ! is_dir( $abs ) ) {
				continue;
			}

			foreach ( $all as $ext ) {
				foreach ( $needles as $name ) {
					$candidate = $name . '.' . $ext;
					if ( file_exists( $abs . $candidate ) ) {
						return array(
							'dir'  => $rel,
							'file' => $candidate,
						);
					}
				}
			}

			$entries = @scandir( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! $entries ) {
				continue;
			}

			$raster_hit = null;
			$svg_hit    = null;
			foreach ( $entries as $entry ) {
				if ( '.' === $entry[0] ) {
					continue;
				}
				$ext  = strtolower( (string) pathinfo( $entry, PATHINFO_EXTENSION ) );
				$base = strtolower( (string) pathinfo( $entry, PATHINFO_FILENAME ) );
				if ( ! in_array( $ext, $all, true ) ) {
					continue;
				}
				if ( ! self::name_matches( $base, $needles ) ) {
					continue;
				}
				$hit = array(
					'dir'  => $rel,
					'file' => $entry,
				);
				if ( in_array( $ext, $raster, true ) ) {
					$raster_hit = $hit;
					break;
				}
				if ( ! $svg_hit ) {
					$svg_hit = $hit;
				}
			}
			if ( $raster_hit ) {
				return $raster_hit;
			}
			if ( $svg_hit ) {
				return $svg_hit;
			}
		}

		return null;
	}

	/**
	 * Search directories (relative => absolute).
	 *
	 * @return array<string,string>
	 */
	protected static function dirs() {
		return array(
			'admin/assets/logos'   => HUB_PATH . 'admin/assets/logos/',
			'admin/assets/logolar' => HUB_PATH . 'admin/assets/logolar/',
			'logolar'              => HUB_PATH . 'logolar/',
		);
	}

	/**
	 * Filename aliases per integration.
	 *
	 * @param string $id Integration id.
	 * @return array<int,string>
	 */
	protected static function aliases( $id ) {
		$map = array(
			'qnb'            => array( 'qnb', 'qnbpay', 'qnb-payfor', 'qnb-finansbank', 'qnbfinsbank' ),
			'qnb_esolutions' => array( 'qnb-dijital-kopru', 'dijital-kopru', 'qnbesolutions' ),
			'vakifbank'  => array( 'vakifbank', 'vakif-bank', 'vakif', 'vakıfbank' ),
			'kuveytturk' => array( 'kuveytturk', 'kuveyt-turk', 'ktpay' ),
			'ziraatpay'  => array( 'ziraatpay', 'ziraat-pay', 'ziraat' ),
			'akbank'     => array( 'akbank', 'akbank-pos' ),
			'iyzico'     => array( 'iyzico', 'iyzipay' ),
			'paytr'      => array( 'paytr', 'pay-tr' ),
			'shopier_pos'=> array( 'shopier-pos' ),
			'tosla'      => array( 'tosla', 'akode', 'aköde' ),
			'garanti'    => array( 'garanti', 'garanti-bbva', 'garantibbva' ),
			'vakifkatilim' => array( 'vakifkatilim', 'vakif-katilim', 'vakıf-katılım' ),
			'posnet'     => array( 'posnet', 'yapikredi', 'yapi-kredi', 'ykb' ),
			'isbank'     => array( 'isbank', 'is-bankasi', 'işbank', 'maximum' ),
			'teb'        => array( 'teb', 'turk-ekonomi', 'türk-ekonomi' ),
			'turkiyefinans' => array( 'turkiyefinans', 'turkiye-finans', 'türkiye-finans' ),
			'ziraatbank' => array( 'ziraatbank', 'ziraat-bankasi', 'ziraat-bankası' ),
			'moka'       => array( 'moka', 'mokaunited', 'moka-united' ),
			'wise'       => array( 'wise', 'transferwise' ),
			'craftgate'  => array( 'craftgate' ),
			'yurtici'   => array( 'yurtici', 'yurtici-kargo', 'yurtiçi', 'yk' ),
			'ptt'       => array( 'ptt', 'ptt-kargo' ),
			'aras'      => array( 'aras', 'aras-kargo' ),
			'dhl'       => array( 'dhl', 'dhl-ecommerce', 'mng', 'mngkargo' ),
			'kolaygelsin' => array( 'kolaygelsin', 'kolay-gelsin', 'sendeo' ),
			'surat'     => array( 'surat', 'surat-kargo', 'sürat' ),
			'hepsijet'  => array( 'hepsijet', 'hepsi-jet', 'hepsijetkargo' ),
			'geliver'   => array( 'geliver' ),
			'navlungo'  => array( 'navlungo' ),
			'netgsm'    => array( 'netgsm' ),
			'vatansms'  => array( 'vatansms', 'vatan-sms' ),
			'verimor'   => array( 'verimor' ),
			'bulksms'   => array( 'bulksms', 'bulk-sms' ),
			'mutlucell' => array( 'mutlucell', 'mutlu-cell' ),
			'telegram'  => array( 'telegram' ),
			'mailjet'   => array( 'mailjet' ),
			'sendgrid'  => array( 'sendgrid', 'send-grid' ),
			'mailgun'   => array( 'mailgun', 'mail-gun' ),
			'brevo'     => array( 'brevo', 'sendinblue' ),
			'amazonses' => array( 'amazonses', 'amazon-ses', 'ses' ),
			'smtp'      => array( 'smtp', 'webifysmtp', 'webify-smtp' ),
			'otp'       => array( 'otp', 'webify-otp' ),
			'passkey'   => array( 'passkey', 'webauthn', 'fido' ),
			'captcha'   => array( 'captcha', 'turnstile', 'recaptcha', 'hcaptcha' ),
			'ssl'       => array( 'ssl', 'https', 'hsts', 'mixed-content' ),
			'forms'     => array( 'forms', 'form', 'contact', 'wpforms' ),
			'cicekci'   => array( 'cicekci', 'cicekci-ozel' ),
			'havale'    => array( 'havale', 'havale-eft', 'eft' ),
			'gib_earsiv'     => array( 'gib-earsiv', 'gib', 'earsiv', 'e-arsiv' ),
			'bizimhesap'     => array( 'bizimhesap', 'bizim-hesap', 'bizimhesap-b2b' ),
			'birfatura'      => array( 'birfatura', 'bir-fatura', 'edonustur' ),
			'trendyol'       => array( 'trendyol', 'trendyol-tr' ),
			'hepsiburada'    => array( 'hepsiburada', 'hepsi-burada', 'hepsiburada-pazaryeri' ),
			'ciceksepeti'    => array( 'ciceksepeti', 'cicek-sepeti' ),
			'amazon'         => array( 'amazon', 'amazon-tr' ),
			'n11'            => array( 'n11', 'n11com' ),
			'idefix'         => array( 'idefix', 'ide-fix' ),
			'shopier'        => array( 'shopier' ),
			'trendyol_efaturam' => array( 'trendyol', 'trendyol-efaturam' ),
			'hb_efaturam'    => array( 'hepsiburada', 'hepsiburada-efaturam' ),
			'dia'            => array( 'dia', 'dia-muhasebe' ),
			'kolaybi'        => array( 'kolaybi', 'kolay-bi' ),
			'uyumsoft'       => array( 'uyumsoft', 'uyum-soft' ),
			'efatura'   => array( 'efatura', 'e-fatura', 'earsiv', 'e-arsiv' ),
			'parasut'   => array( 'parasut', 'paraşüt' ),
			'logo'      => array( 'logo', 'logo-muhasebe', 'logo-tiger' ),
		);
		return isset( $map[ $id ] ) ? $map[ $id ] : array( $id );
	}

	/**
	 * Whether a filename matches any alias.
	 *
	 * @param string             $base Lowercase filename without extension.
	 * @param array<int,string> $needles Aliases.
	 * @return bool
	 */
	protected static function name_matches( $base, $needles ) {
		$normalized = strtolower( str_replace( array( ' ', '_', 'ı', 'İ' ), array( '-', '-', 'i', 'i' ), $base ) );
		foreach ( $needles as $needle ) {
			$needle = strtolower( str_replace( array( ' ', '_', 'ı', 'İ' ), array( '-', '-', 'i', 'i' ), $needle ) );
			if ( $normalized === $needle ) {
				return true;
			}
			if ( preg_match( '/(?:^|-)' . preg_quote( $needle, '/' ) . '(?:-|$)/', $normalized ) ) {
				return true;
			}
		}
		return false;
	}
}
