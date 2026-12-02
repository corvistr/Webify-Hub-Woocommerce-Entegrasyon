<?php
/**
 * Invoice rows, duplicate protection and PDF storage shared by every invoice service.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Invoice_Row
 *
 * Wraps a product or fee line. A discount entered as a negative fee is spread over the rows,
 * because no e-invoice service accepts a negative row.
 */
class Hub_Invoice_Row {

	/**
	 * Order line.
	 *
	 * @var WC_Order_Item
	 */
	protected $item;

	/**
	 * Share that remains after negative fees.
	 *
	 * @var float
	 */
	protected $ratio;

	/**
	 * @param WC_Order_Item $item  Line.
	 * @param float         $ratio Ratio.
	 */
	public function __construct( $item, $ratio ) {
		$this->item  = $item;
		$this->ratio = $ratio;
	}

	/**
	 * Product lines and fees of an order. Shipping stays separate.
	 *
	 * @param WC_Order $order Order.
	 * @return Hub_Invoice_Row[]
	 */
	public static function items( $order ) {
		$plus  = array();
		$gross = 0.0;
		$minus = 0.0;
		foreach ( array_merge( array_values( $order->get_items() ), array_values( $order->get_items( 'fee' ) ) ) as $item ) {
			$sum = (float) $item->get_total() + (float) $item->get_total_tax();
			if ( $sum < 0 ) {
				$minus += $sum;
				continue;
			}
			if ( 0.0 === $sum && 'fee' === $item->get_type() ) {
				continue;
			}
			$gross += $sum;
			$plus[] = $item;
		}
		$ratio = $minus < 0 && $gross > 0 ? max( 0, ( $gross + $minus ) / $gross ) : 1.0;
		$rows  = array();
		foreach ( $plus as $item ) {
			$rows[] = new self( $item, $ratio );
		}
		return $rows;
	}

	/** @return int */
	public function get_id() {
		return $this->item->get_id();
	}

	/** @return string */
	public function get_name() {
		$name = $this->item->get_name();
		return '' !== (string) $name ? $name : __( 'Hizmet bedeli', 'hub-entegrasyon' );
	}

	/** @return float */
	public function get_quantity() {
		return $this->item instanceof WC_Order_Item_Product ? (float) $this->item->get_quantity() : 1.0;
	}

	/** @return float */
	public function get_total() {
		return (float) $this->item->get_total() * $this->ratio;
	}

	/** @return float */
	public function get_total_tax() {
		return (float) $this->item->get_total_tax() * $this->ratio;
	}

	/** @return float */
	public function get_subtotal() {
		return $this->item instanceof WC_Order_Item_Product ? (float) $this->item->get_subtotal() : (float) $this->item->get_total();
	}

	/** @return WC_Product|false|null */
	public function get_product() {
		return $this->item instanceof WC_Order_Item_Product ? $this->item->get_product() : null;
	}

	/** @return int */
	public function get_product_id() {
		return $this->item instanceof WC_Order_Item_Product ? (int) $this->item->get_product_id() : 0;
	}

	/** @return array */
	public function get_taxes() {
		return $this->item->get_taxes();
	}

	/** @return WC_Order|false */
	public function get_order() {
		return $this->item->get_order();
	}

	/**
	 * Checks before any invoice call: currency, and one request at a time per order.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $service Service id.
	 * @return true|WP_Error
	 */
	public static function gate( $order, $service ) {
		if ( ! in_array( $order->get_currency(), array( 'TRY', 'TL', '' ), true ) ) {
			return new WP_Error( 'hub_currency', sprintf( /* translators: %s: currency */ __( 'Sipariş %s ile ödenmiş. Kur bilgisi olmadan TL fatura kesilemez; bu faturayı kendi panelinizden kesin.', 'hub-entegrasyon' ), $order->get_currency() ) );
		}
		if ( (float) $order->get_total() <= 0 ) {
			return new WP_Error( 'hub_zero', __( 'Tutarı 0 olan siparişe fatura kesilmez.', 'hub-entegrasyon' ) );
		}
		$lock = 'hub_inv_lock_' . $service . '_' . $order->get_id();
		if ( ! add_option( $lock, time(), '', 'no' ) ) {
			if ( time() - (int) get_option( $lock ) > 300 ) {
				delete_option( $lock );
			}
			return new WP_Error( 'hub_busy', __( 'Bu siparişin faturası şu anda oluşturuluyor. Birkaç dakika sonra sayfayı yenileyin.', 'hub-entegrasyon' ) );
		}
		register_shutdown_function( 'delete_option', $lock );
		return true;
	}

	/**
	 * Save an invoice PDF under a name nobody can guess.
	 *
	 * @param string $folder   hub-parasut, hub-kolaybi or hub-uyumsoft.
	 * @param int    $order_id Order id.
	 * @param string $raw      PDF bytes.
	 * @return string|WP_Error Path below uploads.
	 */
	public static function store_pdf( $folder, $order_id, $raw ) {
		// A remote service must never be able to place PHP code below uploads.
		if ( ! is_string( $raw ) || 0 !== strpos( $raw, '%PDF' ) || false !== stripos( $raw, '<?php' ) ) {
			return new WP_Error( 'hub_pdf', __( 'Servisten gelen dosya geçerli bir PDF değil.', 'hub-entegrasyon' ) );
		}
		$base = trailingslashit( wp_upload_dir()['basedir'] );
		if ( ! wp_mkdir_p( $base . $folder ) ) {
			return new WP_Error( 'hub_pdf', __( 'PDF klasörü açılamadı.', 'hub-entegrasyon' ) );
		}
		self::guard_folder( $base . $folder );
		$old = glob( $base . $folder . '/fatura-' . (int) $order_id . '-*.pdf' );
		$rel = $folder . '/fatura-' . (int) $order_id . '-' . bin2hex( random_bytes( 16 ) ) . '.pdf';
		// phpcs:disable WordPress.WP.AlternativeFunctions
		if ( false === file_put_contents( $base . $rel, $raw ) ) {
			return new WP_Error( 'hub_pdf', __( 'PDF kaydedilemedi.', 'hub-entegrasyon' ) );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions
		foreach ( is_array( $old ) ? $old : array() as $file ) {
			wp_delete_file( $file );
		}
		return $rel;
	}

	/**
	 * Full path of a stored invoice PDF. Follows files renamed by the 1.1.0 upgrade.
	 *
	 * @param string $rel Path below uploads, from order meta.
	 * @return string Empty when missing.
	 */
	public static function pdf_path( $rel ) {
		if ( ! preg_match( '#^(hub-(?:parasut|kolaybi|uyumsoft)/fatura-\d+)(?:-[a-f0-9]{32})?\.pdf$#', (string) $rel, $m ) ) {
			return '';
		}
		$base = trailingslashit( wp_upload_dir()['basedir'] );
		if ( is_readable( $base . $rel ) ) {
			return $base . $rel;
		}
		$found = glob( $base . $m[1] . '-*.pdf' );
		return $found ? $found[0] : '';
	}

	/**
	 * Rename PDFs stored under guessable names by versions before 1.1.0.
	 */
	public static function protect_old() {
		$base = trailingslashit( wp_upload_dir()['basedir'] );
		foreach ( array( 'hub-parasut', 'hub-kolaybi', 'hub-uyumsoft' ) as $folder ) {
			if ( ! is_dir( $base . $folder ) ) {
				continue;
			}
			self::guard_folder( $base . $folder );
			$files = glob( $base . $folder . '/fatura-*.pdf' );
			foreach ( is_array( $files ) ? $files : array() as $file ) {
				if ( preg_match( '/^fatura-\d+\.pdf$/', basename( $file ) ) ) {
					rename( $file, substr( $file, 0, -4 ) . '-' . bin2hex( random_bytes( 16 ) ) . '.pdf' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				}
			}
		}
	}

	/**
	 * Close a folder to the web (Apache) and to listings.
	 *
	 * @param string $dir Folder.
	 */
	protected static function guard_folder( $dir ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions
		if ( ! file_exists( $dir . '/index.html' ) ) {
			file_put_contents( $dir . '/index.html', '' );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions
	}
}
