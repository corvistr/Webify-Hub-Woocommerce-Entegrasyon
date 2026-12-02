<?php
/**
 * Shopier REST API.
 *
 * @package Hub_Entegrasyon
 * @link https://developer.shopier.com/docs/overview
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Shopier
 */
class Hub_API_Shopier {

	const HOST = 'https://api.shopier.com/v1/';

	/**
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		$shop = self::call( $settings, 'GET', 'shop/settings', null );
		if ( is_wp_error( $shop ) ) {
			return $shop;
		}
		$hook = self::ensure_hooks( $settings );
		$note = __( 'Shopier bağlantısı açıldı.', 'hub-entegrasyon' );
		if ( is_wp_error( $hook ) ) {
			$note .= ' ' . $hook->get_error_message();
		}
		return array( 'message' => $note );
	}

	/**
	 * @param array $settings Settings.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function categories( $settings ) {
		return self::pages( $settings, 'categories', array() );
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $status   unfulfilled or fulfilled.
	 * @param int    $pages    Page cap.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function orders( $settings, $status, $pages = 2 ) {
		return self::pages(
			$settings,
			'orders',
			array(
				'fulfillmentStatus' => $status,
			),
			$pages
		);
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $id       Order id.
	 * @param string $company  Shopier carrier code.
	 * @param string $tracking Tracking number.
	 * @param string $type     physical or digital.
	 * @return array|WP_Error
	 */
	public static function fulfill( $settings, $id, $company, $tracking, $type = 'physical' ) {
		$body = array(
			'productType'     => 'digital' === $type ? 'digital' : 'physical',
			'shippingCompany' => $company,
			'trackingNumber'  => $tracking,
		);
		if ( 'digital' === $type ) {
			$body['note'] = __( 'Dijital teslim', 'hub-entegrasyon' );
		}
		return self::call(
			$settings,
			'PUT',
			'orders/' . rawurlencode( $id ),
			array(
				'fulfillments' => $body,
			)
		);
	}

	/**
	 * @param array $settings Settings.
	 * @param array $body     Product body.
	 * @return array|WP_Error
	 */
	public static function create_product( $settings, $body ) {
		return self::call( $settings, 'POST', 'products', $body );
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $id       Product id.
	 * @param array  $body     Product body.
	 * @return array|WP_Error
	 */
	public static function update_product( $settings, $id, $body ) {
		return self::call( $settings, 'PUT', 'products/' . rawurlencode( $id ), $body );
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $title    Variation title.
	 * @return string|WP_Error
	 */
	public static function ensure_variation( $settings, $title ) {
		$title = trim( $title );
		$key   = self::fold( $title );
		$lex   = self::lex();
		if ( isset( $lex['variations'][ $key ] ) ) {
			return (string) $lex['variations'][ $key ];
		}
		$rows = self::pages( $settings, 'variations', array(), 4 );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		foreach ( $rows as $row ) {
			$name = isset( $row['title'] ) ? self::fold( (string) $row['title'] ) : '';
			if ( $name === $key && ! empty( $row['id'] ) ) {
				$lex['variations'][ $key ] = (string) $row['id'];
				self::save_lex( $lex );
				return (string) $row['id'];
			}
		}
		$made = self::call( $settings, 'POST', 'variations', array( 'title' => $title ) );
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		$id = isset( $made['id'] ) ? (string) $made['id'] : '';
		if ( '' === $id ) {
			return new WP_Error( 'hub_shopier', __( 'Shopier varyasyon kimliği dönmedi.', 'hub-entegrasyon' ) );
		}
		$lex['variations'][ $key ] = $id;
		self::save_lex( $lex );
		return $id;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $variation Variation id.
	 * @param string $title     Selection title.
	 * @return string|WP_Error
	 */
	public static function ensure_selection( $settings, $variation, $title ) {
		$title = trim( $title );
		$key   = $variation . '|' . self::fold( $title );
		$lex   = self::lex();
		if ( isset( $lex['selections'][ $key ] ) ) {
			return (string) $lex['selections'][ $key ];
		}
		$rows = self::pages( $settings, 'selections', array(), 8 );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		foreach ( $rows as $row ) {
			$vid  = isset( $row['variationId'] ) ? (string) $row['variationId'] : '';
			$name = isset( $row['title'] ) ? self::fold( (string) $row['title'] ) : '';
			if ( $vid === $variation && $name === self::fold( $title ) && ! empty( $row['id'] ) ) {
				$lex['selections'][ $key ] = (string) $row['id'];
				self::save_lex( $lex );
				return (string) $row['id'];
			}
		}
		$made = self::call(
			$settings,
			'POST',
			'selections',
			array(
				'variationId' => $variation,
				'title'       => $title,
			)
		);
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		$id = isset( $made['id'] ) ? (string) $made['id'] : '';
		if ( '' === $id ) {
			return new WP_Error( 'hub_shopier', __( 'Shopier seçenek kimliği dönmedi.', 'hub-entegrasyon' ) );
		}
		$lex['selections'][ $key ] = $id;
		self::save_lex( $lex );
		return $id;
	}

	/**
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function ensure_hooks( $settings ) {
		$url = rest_url( 'hub/v1/shopier/webhook' );
		if ( 0 !== strpos( $url, 'https://' ) ) {
			return new WP_Error( 'hub_shopier', __( 'Webhook için site adresi https olmalıdır. Siparişler saatlik kontrolle de alınır.', 'hub-entegrasyon' ) );
		}
		$tokens = get_option( 'hub_shopier_hook_tokens', array() );
		if ( ! is_array( $tokens ) ) {
			$tokens = array();
		}
		$have = array();
		$list = self::pages( $settings, 'webhooks', array(), 4 );
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		foreach ( $list as $row ) {
			$event = isset( $row['event'] ) ? (string) $row['event'] : '';
			$link  = isset( $row['url'] ) ? (string) $row['url'] : '';
			if ( $link !== $url || '' === $event ) {
				continue;
			}
			if ( ! empty( $tokens[ $event ] ) ) {
				$have[ $event ] = true;
			} elseif ( ! empty( $row['id'] ) ) {
				// The token is shown once. Without it the hook cannot be verified, so open it again.
				self::call( $settings, 'DELETE', 'webhooks/' . rawurlencode( (string) $row['id'] ), null );
			}
		}
		foreach ( array( 'order.created', 'order.fulfilled', 'order.addressUpdated', 'refund.updated' ) as $event ) {
			if ( ! empty( $have[ $event ] ) ) {
				continue;
			}
			$made = self::call(
				$settings,
				'POST',
				'webhooks',
				array(
					'event' => $event,
					'url'   => $url,
				)
			);
			if ( is_wp_error( $made ) ) {
				return $made;
			}
			if ( ! empty( $made['token'] ) ) {
				$tokens[ $event ] = (string) $made['token'];
				update_option( 'hub_shopier_hook_tokens', $tokens, false );
			}
		}
		return true;
	}

	/**
	 * @param array      $settings Settings.
	 * @param string     $path     Path.
	 * @param array      $query    Query.
	 * @param int        $cap      Max pages.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	private static function pages( $settings, $path, $query, $cap = 20 ) {
		$out  = array();
		$page = 1;
		do {
			$query['limit'] = 50;
			$query['page']  = $page;
			$res            = self::call( $settings, 'GET', $path . '?' . http_build_query( $query ), null, true );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$rows = isset( $res['json'] ) && is_array( $res['json'] ) ? $res['json'] : array();
			if ( isset( $rows['data'] ) && is_array( $rows['data'] ) ) {
				$rows = $rows['data'];
			}
			$total = isset( $res['pages'] ) ? (int) $res['pages'] : 0;
			foreach ( $rows as $row ) {
				if ( is_array( $row ) ) {
					$out[] = $row;
				}
			}
			if ( count( $rows ) < 50 ) {
				break;
			}
			$page++;
		} while ( $page <= $cap && ( $total < 1 || $page <= $total ) );
		return $out;
	}

	/**
	 * @param array      $settings Settings.
	 * @param string     $method   Method.
	 * @param string     $path     Path.
	 * @param array|null $body     Body.
	 * @param bool       $meta     Include page count.
	 * @return array|WP_Error
	 */
	private static function call( $settings, $method, $path, $body, $meta = false ) {
		$token = isset( $settings['token'] ) ? trim( (string) $settings['token'] ) : '';
		if ( '' === $token ) {
			return new WP_Error( 'hub_shopier', __( 'Kişisel erişim anahtarı gerekli.', 'hub-entegrasyon' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( self::HOST . ltrim( $path, '/' ), $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $json ) ) {
			$json = array();
		}
		if ( $code < 200 || $code >= 300 ) {
			$message = '';
			if ( ! empty( $json['message'] ) && is_string( $json['message'] ) ) {
				$message = $json['message'];
			} elseif ( ! empty( $json['error'] ) && is_string( $json['error'] ) ) {
				$message = $json['error'];
			}
			if ( '' === $message ) {
				$message = sprintf( __( 'Shopier yanıtı %d.', 'hub-entegrasyon' ), $code );
			}
			return new WP_Error( 'hub_shopier', $message );
		}
		if ( $meta ) {
			return array(
				'json'  => $json,
				'pages' => (int) wp_remote_retrieve_header( $res, 'shopier-pagination-total-pages' ),
			);
		}
		return $json;
	}

	/**
	 * @return array<string,array<string,string>>
	 */
	private static function lex() {
		$lex = get_option( 'hub_shopier_lex', array() );
		if ( ! is_array( $lex ) ) {
			$lex = array();
		}
		if ( ! isset( $lex['variations'] ) || ! is_array( $lex['variations'] ) ) {
			$lex['variations'] = array();
		}
		if ( ! isset( $lex['selections'] ) || ! is_array( $lex['selections'] ) ) {
			$lex['selections'] = array();
		}
		return $lex;
	}

	/**
	 * @param array $lex Lexicon.
	 */
	private static function save_lex( $lex ) {
		update_option( 'hub_shopier_lex', $lex, false );
	}

	/**
	 * @param string $text Text.
	 * @return string
	 */
	private static function fold( $text ) {
		$text = trim( $text );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}
}
