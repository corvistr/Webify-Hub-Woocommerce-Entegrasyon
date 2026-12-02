<?php
/**
 * Webify Analitik & Doğrulama — Google Analytics, GTM, Search Console, Clarity, Yandex.
 *
 * Injects verification meta tags in <head> and tracking scripts in header/footer.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Analytics
 */
class Hub_Analytics {

	/**
	 * Hooks.
	 */
	public static function register() {
		if ( ! Hub_Settings::is_enabled( 'analytics' ) ) {
			return;
		}
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		add_action( 'wp_body_open', array( __CLASS__, 'body_open' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 99 );
	}

	/**
	 * @return true|WP_Error|array<string,string>
	 */
	public static function test() {
		$s = Hub_Settings::get( 'analytics' );
		$active = array();
		if ( ! empty( $s['ga_id'] ) )          $active[] = 'GA4';
		if ( ! empty( $s['gtm_id'] ) )         $active[] = 'GTM';
		if ( ! empty( $s['gsc_code'] ) )       $active[] = 'Search Console';
		if ( ! empty( $s['clarity_id'] ) )     $active[] = 'Clarity';
		if ( ! empty( $s['yandex_code'] ) )    $active[] = 'Yandex';
		if ( ! empty( $s['fbpixel_id'] ) )     $active[] = 'Meta Pixel';
		if ( ! empty( $s['custom_head'] ) )     $active[] = 'Özel Head';
		if ( ! empty( $s['custom_footer'] ) )   $active[] = 'Özel Footer';

		if ( empty( $active ) ) {
			return new WP_Error( 'hub_analytics', __( 'Henüz hiçbir kod girilmemiş.', 'hub-entegrasyon' ) );
		}
		return array(
			'message' => sprintf( __( 'Aktif: %s', 'hub-entegrasyon' ), implode( ', ', $active ) ),
		);
	}

	/**
	 * Output in <head>.
	 */
	public static function head() {
		if ( self::skip() ) {
			return;
		}
		$s = Hub_Settings::get( 'analytics' );

		// Google Search Console
		if ( ! empty( $s['gsc_code'] ) ) {
			$code = self::extract_content( $s['gsc_code'] );
			echo '<meta name="google-site-verification" content="' . esc_attr( $code ) . '" />' . "\n";
		}

		// Yandex Webmaster
		if ( ! empty( $s['yandex_code'] ) ) {
			$code = self::extract_content( $s['yandex_code'] );
			echo '<meta name="yandex-verification" content="' . esc_attr( $code ) . '" />' . "\n";
		}

		// Google Analytics 4 (gtag.js)
		if ( ! empty( $s['ga_id'] ) ) {
			$ga = sanitize_text_field( $s['ga_id'] );
			echo '<script async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr( $ga ) . '"></script>' . "\n";
			echo "<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','" . esc_js( $ga ) . "');</script>\n";
		}

		// Google Tag Manager — head part
		if ( ! empty( $s['gtm_id'] ) ) {
			$gtm = sanitize_text_field( $s['gtm_id'] );
			echo "<!-- Google Tag Manager -->\n";
			echo "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','" . esc_js( $gtm ) . "');</script>\n";
			echo "<!-- End Google Tag Manager -->\n";
		}

		// Microsoft Clarity
		if ( ! empty( $s['clarity_id'] ) ) {
			$cid = sanitize_text_field( $s['clarity_id'] );
			echo "<!-- Clarity -->\n";
			echo "<script type=\"text/javascript\">(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src=\"https://www.clarity.ms/tag/\"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,\"clarity\",\"script\",\"" . esc_js( $cid ) . "\");</script>\n";
		}

		// Meta Pixel (Facebook)
		if ( ! empty( $s['fbpixel_id'] ) ) {
			$px = sanitize_text_field( $s['fbpixel_id'] );
			echo "<!-- Meta Pixel -->\n";
			echo "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','" . esc_js( $px ) . "');fbq('track','PageView');</script>\n";
			echo '<noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id=' . esc_attr( $px ) . '&ev=PageView&noscript=1" /></noscript>' . "\n";
		}

		// Custom head code
		if ( ! empty( $s['custom_head'] ) ) {
			echo "<!-- Hub Custom Head -->\n";
			echo $s['custom_head'] . "\n";
		}
	}

	/**
	 * Output right after <body>.
	 */
	public static function body_open() {
		if ( self::skip() ) {
			return;
		}
		$s = Hub_Settings::get( 'analytics' );

		// GTM noscript
		if ( ! empty( $s['gtm_id'] ) ) {
			$gtm = sanitize_text_field( $s['gtm_id'] );
			echo '<!-- Google Tag Manager (noscript) --><noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . esc_attr( $gtm ) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript><!-- End Google Tag Manager (noscript) -->' . "\n";
		}
	}

	/**
	 * Output before </body>.
	 */
	public static function footer() {
		if ( self::skip() ) {
			return;
		}
		$s = Hub_Settings::get( 'analytics' );

		if ( ! empty( $s['custom_footer'] ) ) {
			echo "<!-- Hub Custom Footer -->\n";
			echo $s['custom_footer'] . "\n";
		}
	}

	/* ───────── Helpers ───────── */

	/**
	 * Skip output for admin users if hide_admin is on.
	 *
	 * @return bool
	 */
	private static function skip() {
		$s = Hub_Settings::get( 'analytics' );
		if ( ! empty( $s['hide_admin'] ) && 'yes' === $s['hide_admin'] && current_user_can( 'manage_options' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Extract content value from a meta tag or return as-is.
	 * Accepts full <meta> tag or just the content value.
	 *
	 * @param string $input Raw input.
	 * @return string
	 */
	private static function extract_content( $input ) {
		$input = trim( $input );
		if ( preg_match( '/content\s*=\s*["\']([^"\']+)["\']/i', $input, $m ) ) {
			return sanitize_text_field( $m[1] );
		}
		return sanitize_text_field( $input );
	}
}
