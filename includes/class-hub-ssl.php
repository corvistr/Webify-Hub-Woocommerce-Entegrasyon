<?php
/**
 * Webify SSL — HTTP → HTTPS yönlendirme ve mixed content düzeltme (Really Simple SSL benzeri).
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Ssl
 */
class Hub_Ssl {

	/**
	 * Hooks.
	 */
	public static function register() {
		if ( ! Hub_Settings::is_enabled( 'ssl' ) ) {
			return;
		}

		// Erken yönlendirme (mümkün olduğunca önce).
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_redirect' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 1 );
		add_action( 'login_init', array( __CLASS__, 'maybe_redirect' ), 1 );

		if ( self::opt_yes( 'force_wp_urls' ) ) {
			add_filter( 'home_url', array( __CLASS__, 'force_https_url' ), 99, 1 );
			add_filter( 'site_url', array( __CLASS__, 'force_https_url' ), 99, 1 );
			add_filter( 'wp_get_attachment_url', array( __CLASS__, 'force_https_url' ), 99, 1 );
			add_filter( 'content_url', array( __CLASS__, 'force_https_url' ), 99, 1 );
			add_filter( 'plugins_url', array( __CLASS__, 'force_https_url' ), 99, 1 );
		}

		if ( self::opt_yes( 'fix_mixed' ) ) {
			add_action( 'init', array( __CLASS__, 'register_mixed_filters' ), 5 );
			add_action( 'template_redirect', array( __CLASS__, 'start_buffer' ), 0 );
		}

		if ( self::opt_yes( 'hsts' ) ) {
			add_action( 'send_headers', array( __CLASS__, 'send_hsts' ) );
		}
	}

	/**
	 * @return array{message:string}|WP_Error
	 */
	public static function test() {
		$host = self::host();
		if ( '' === $host ) {
			return new WP_Error( 'hub_ssl', __( 'Site adresi okunamadı.', 'hub-entegrasyon' ) );
		}

		$https_url = 'https://' . $host . '/';
		$response  = wp_remote_get(
			$https_url,
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'sslverify'   => true,
			)
		);

		$parts = array();
		$parts[] = self::request_is_ssl()
			? __( 'Bu istek HTTPS üzerinden.', 'hub-entegrasyon' )
			: __( 'Bu istek henüz HTTP.', 'hub-entegrasyon' );

		if ( is_wp_error( $response ) ) {
			$parts[] = sprintf(
				/* translators: %s: error */
				__( 'HTTPS erişim uyarısı: %s (sertifika / DNS kontrol edin).', 'hub-entegrasyon' ),
				$response->get_error_message()
			);
		} else {
			$code = (int) wp_remote_retrieve_response_code( $response );
			$parts[] = sprintf(
				/* translators: %d: HTTP status */
				__( 'HTTPS yanıt kodu: %d', 'hub-entegrasyon' ),
				$code
			);
		}

		$flags = array();
		if ( self::opt_yes( 'force_redirect' ) ) {
			$flags[] = '301 yönlendirme';
		}
		if ( self::opt_yes( 'fix_mixed' ) ) {
			$flags[] = 'mixed content';
		}
		if ( self::opt_yes( 'force_wp_urls' ) ) {
			$flags[] = 'WP URL HTTPS';
		}
		if ( self::opt_yes( 'hsts' ) ) {
			$flags[] = 'HSTS';
		}
		if ( ! empty( $flags ) ) {
			$parts[] = __( 'Aktif:', 'hub-entegrasyon' ) . ' ' . implode( ', ', $flags );
		}

		return array( 'message' => implode( ' ', $parts ) );
	}

	/* ——— Settings ——— */

	/**
	 * @param string $key Setting key.
	 * @return bool
	 */
	protected static function opt_yes( $key ) {
		$s = Hub_Settings::get( 'ssl' );
		return 'yes' === ( $s[ $key ] ?? 'no' );
	}

	/**
	 * @return string
	 */
	protected static function host() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return is_string( $host ) ? $host : '';
	}

	/**
	 * @return string
	 */
	protected static function http_home() {
		$host = self::host();
		return '' !== $host ? 'http://' . $host : '';
	}

	/**
	 * @return string
	 */
	protected static function https_home() {
		$host = self::host();
		return '' !== $host ? 'https://' . $host : '';
	}

	/* ——— Redirect ——— */

	public static function maybe_redirect() {
		if ( ! self::opt_yes( 'force_redirect' ) ) {
			return;
		}
		if ( self::request_is_ssl() ) {
			return;
		}
		if ( self::should_skip_redirect() ) {
			return;
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( (string) wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$home = strtolower( (string) self::host() );
		$bare = preg_replace( '/^www\./', '', preg_replace( '/:\d+$/', '', $home ) );
		// The Host header is set by the visitor: never redirect to a foreign domain.
		if ( ! in_array( $host, array( $bare, 'www.' . $bare ), true ) ) {
			$host = $home;
		}
		if ( '' === $host ) {
			return;
		}

		$target = 'https://' . $host . $uri;
		$status = self::redirect_status();

		if ( ! headers_sent() ) {
			wp_redirect( $target, $status );
			exit;
		}
	}

	/**
	 * @return int
	 */
	protected static function redirect_status() {
		$s = Hub_Settings::get( 'ssl' );
		$code = isset( $s['redirect_code'] ) ? (string) $s['redirect_code'] : '301';
		return '302' === $code ? 302 : 301;
	}

	/**
	 * @return bool
	 */
	protected static function should_skip_redirect() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return true;
		}
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			// AJAX URL genelde site URL’sinden gelir; yine de HTTPS’e zorlama isteğe bağlı.
			return false;
		}
		if ( is_admin() && ! self::opt_yes( 'include_admin' ) ) {
			// wp-admin / admin-ajax ayrı: login_init zaten ayrı hook.
			$script = isset( $_SERVER['SCRIPT_NAME'] ) ? (string) $_SERVER['SCRIPT_NAME'] : '';
			if ( false !== strpos( $script, 'wp-login.php' ) ) {
				return ! self::opt_yes( 'include_login' );
			}
			return true;
		}
		if ( ! self::opt_yes( 'include_login' ) ) {
			$pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
			if ( 'wp-login.php' === $pagenow ) {
				return true;
			}
			$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
			if ( false !== strpos( $uri, 'wp-login.php' ) ) {
				return true;
			}
		}

		$exclude = self::exclude_paths();
		if ( empty( $exclude ) ) {
			return false;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		foreach ( $exclude as $ex ) {
			if ( '' !== $ex && 0 === strpos( $path, $ex ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return array<int,string>
	 */
	protected static function exclude_paths() {
		$s = Hub_Settings::get( 'ssl' );
		$raw = isset( $s['exclude_paths'] ) ? (string) $s['exclude_paths'] : '';
		if ( '' === trim( $raw ) ) {
			return array();
		}
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$out   = array();
		foreach ( (array) $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || '#' === $line[0] ) {
				continue;
			}
			if ( '/' !== $line[0] ) {
				$line = '/' . $line;
			}
			$out[] = $line;
		}
		return $out;
	}

	/**
	 * Proxy / Cloudflare / load balancer dahil SSL algılama.
	 *
	 * @return bool
	 */
	public static function request_is_ssl() {
		if ( is_ssl() ) {
			return true;
		}
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) {
			$proto = strtolower( (string) wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) );
			if ( false !== strpos( $proto, 'https' ) ) {
				return true;
			}
		}
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_SSL'] ) && 'on' === strtolower( (string) wp_unslash( $_SERVER['HTTP_X_FORWARDED_SSL'] ) ) ) {
			return true;
		}
		if ( ! empty( $_SERVER['HTTP_CF_VISITOR'] ) ) {
			$cf = (string) wp_unslash( $_SERVER['HTTP_CF_VISITOR'] );
			if ( false !== strpos( $cf, 'https' ) ) {
				return true;
			}
		}
		return false;
	}

	/* ——— URL force ——— */

	/**
	 * @param string $url URL.
	 * @return string
	 */
	public static function force_https_url( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return $url;
		}
		if ( 0 === stripos( $url, 'http://' ) ) {
			return 'https://' . substr( $url, 7 );
		}
		return $url;
	}

	/* ——— Mixed content ——— */

	public static function register_mixed_filters() {
		$filters = array(
			'the_content',
			'the_excerpt',
			'widget_text',
			'widget_text_content',
			'wp_get_custom_css',
		);
		foreach ( $filters as $f ) {
			add_filter( $f, array( __CLASS__, 'fix_mixed_content' ), 99 );
		}
		add_filter( 'script_loader_src', array( __CLASS__, 'force_https_url' ), 99 );
		add_filter( 'style_loader_src', array( __CLASS__, 'force_https_url' ), 99 );
		add_filter( 'wp_get_attachment_url', array( __CLASS__, 'force_https_url' ), 99 );
	}

	public static function start_buffer() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}
		ob_start( array( __CLASS__, 'fix_mixed_content' ) );
	}

	/**
	 * Site host’undaki http:// linklerini https:// yapar.
	 *
	 * @param string $html HTML / metin.
	 * @return string
	 */
	public static function fix_mixed_content( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}
		$http  = self::http_home();
		$https = self::https_home();
		if ( '' === $http || '' === $https ) {
			return $html;
		}

		// http://domain ve //domain (scheme-relative site) için.
		$html = str_ireplace( $http, $https, $html );

		// Yaygın http://www. / non-www varyasyonu.
		$host = self::host();
		if ( '' !== $host ) {
			$alt = ( 0 === strpos( $host, 'www.' ) ) ? substr( $host, 4 ) : 'www.' . $host;
			$html = str_ireplace( 'http://' . $alt, 'https://' . $alt, $html );
		}

		return $html;
	}

	/* ——— HSTS ——— */

	public static function send_hsts() {
		if ( ! self::request_is_ssl() || headers_sent() ) {
			return;
		}
		$s      = Hub_Settings::get( 'ssl' );
		$maxage = isset( $s['hsts_max_age'] ) ? absint( $s['hsts_max_age'] ) : 31536000;
		if ( $maxage < 3600 ) {
			$maxage = 3600;
		}
		$header = 'max-age=' . $maxage;
		if ( self::opt_yes( 'hsts_subdomains' ) ) {
			$header .= '; includeSubDomains';
		}
		if ( self::opt_yes( 'hsts_preload' ) ) {
			$header .= '; preload';
		}
		header( 'Strict-Transport-Security: ' . $header );
	}
}
