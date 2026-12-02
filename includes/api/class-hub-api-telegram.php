<?php
/**
 * Telegram bot for order notices.
 *
 * Bot API: https://api.telegram.org/bot
 * Linking follows the WooTelegram idea: each WordPress user sends a personal key to the bot.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Telegram
 */
class Hub_API_Telegram {

	const API  = 'https://api.telegram.org/bot';
	const META = 'hub_telegram_chat';

	/**
	 * Confirm the token and register the webhook when the site is https.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		$token = isset( $settings['token'] ) ? trim( (string) $settings['token'] ) : '';
		if ( '' === $token ) {
			return new WP_Error( 'hub_cfg', __( 'Bot token gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$me = self::call( $token, 'getMe', array() );
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		$name = isset( $me['username'] ) ? (string) $me['username'] : '';
		$hook = self::hook_url();
		if ( 0 !== strpos( $hook, 'https://' ) ) {
			return array(
				'message' => sprintf(
					/* translators: %s: bot username */
					__( 'Bot @%s doğrulandı. Webhook için site adresi https olmalı.', 'hub-entegrasyon' ),
					$name
				),
			);
		}
		$set = self::call(
			$token,
			'setWebhook',
			array(
				'url'          => $hook,
				'secret_token' => self::hook_secret(),
			)
		);
		if ( is_wp_error( $set ) ) {
			return $set;
		}
		return array(
			'message' => sprintf(
				/* translators: %s: bot username */
				__( 'Bot @%s bağlandı. Kullanım rehberindeki komutu bota özelden gönderin.', 'hub-entegrasyon' ),
				$name
			),
		);
	}

	/**
	 * Incoming Bot API update.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function webhook( $request ) {
		$given = (string) $request->get_header( 'x-telegram-bot-api-secret-token' );
		$want  = self::hook_secret();
		if ( strlen( $given ) !== strlen( $want ) || ! hash_equals( $want, $given ) ) {
			return new WP_Error( 'hub_telegram', __( 'Webhook imzası geçersiz.', 'hub-entegrasyon' ), array( 'status' => 403 ) );
		}
		$body    = $request->get_json_params();
		$message = ( is_array( $body ) && isset( $body['message'] ) && is_array( $body['message'] ) ) ? $body['message'] : array();
		$text    = isset( $message['text'] ) ? trim( (string) $message['text'] ) : '';
		$chat    = isset( $message['chat'] ) && is_array( $message['chat'] ) ? $message['chat'] : array();
		$chat_id = isset( $chat['id'] ) ? (string) $chat['id'] : '';
		$type    = isset( $chat['type'] ) ? (string) $chat['type'] : '';
		if ( '' === $chat_id || '' === $text ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}
		$settings = Hub_Settings::get( 'telegram' );
		$token    = isset( $settings['token'] ) ? (string) $settings['token'] : '';
		if ( '' === $token || ! Hub_Settings::is_enabled( 'telegram' ) ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}

		if ( in_array( $type, array( 'group', 'supergroup' ), true ) && self::is_group_command( $text ) ) {
			$settings['group_id'] = $chat_id;
			Hub_Settings::update( 'telegram', $settings );
			self::send( $token, $chat_id, __( 'Yönetici grubu kaydedildi. Sipariş bildirimleri bu gruba gelir.', 'hub-entegrasyon' ) );
			return rest_ensure_response( array( 'ok' => true ) );
		}

		if ( 'private' === $type ) {
			$user_id = self::user_from_text( $text );
			if ( $user_id > 0 && get_userdata( $user_id ) ) {
				update_user_meta( $user_id, self::META, $chat_id );
				self::send( $token, $chat_id, __( 'Hesabınız bağlandı. Sipariş bildirimleri bu sohbete gelir.', 'hub-entegrasyon' ) );
			} else {
				self::send( $token, $chat_id, __( 'Komut tanınmadı. Hesabım sayfasındaki veya panel rehberindeki komutu olduğu gibi gönderin.', 'hub-entegrasyon' ) );
			}
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Order status notice.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $status Status.
	 * @return void
	 */
	public static function on_status( $order, $status ) {
		if ( 'processing' === $status ) {
			self::notify( $order, 'processing' );
		} elseif ( 'completed' === $status ) {
			self::notify( $order, 'completed' );
		}
	}

	/**
	 * Shipment created.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function on_shipped( $order ) {
		self::notify( $order, 'shipped' );
	}

	/**
	 * Personal command for one WordPress user.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	public static function command( $user_id ) {
		$user_id = absint( $user_id );
		$sig     = substr( hash_hmac( 'sha256', (string) $user_id, wp_salt( 'auth' ) ), 0, 16 );
		return '/bagla ' . $user_id . '.' . $sig;
	}

	/**
	 * Command that links an admin group.
	 *
	 * @param int $user_id Manager.
	 * @return string
	 */
	public static function group_command( $user_id ) {
		$user_id = absint( $user_id );
		return '/grup ' . $user_id . '.' . substr( hash_hmac( 'sha256', 'grup|' . $user_id, wp_salt( 'auth' ) ), 0, 16 );
	}

	/**
	 * Account dashboard hint for customers.
	 *
	 * @return void
	 */
	public static function account_box() {
		if ( ! Hub_Settings::is_enabled( 'telegram' ) || ! is_user_logged_in() ) {
			return;
		}
		echo '<p>' . esc_html__( 'Telegram bildirimi için botunuza şu komutu özelden gönderin:', 'hub-entegrasyon' ) . ' <code>' . esc_html( self::command( get_current_user_id() ) ) . '</code></p>';
	}

	/**
	 * @param WC_Order $order Order.
	 * @param string   $event Event.
	 * @return void
	 */
	protected static function notify( $order, $event ) {
		if ( ! $order instanceof WC_Order || ! Hub_Settings::is_enabled( 'telegram' ) ) {
			return;
		}
		if ( $order->get_meta( '_hub_tg_' . $event ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'telegram' );
		if ( 'yes' !== ( $settings[ 'notify_' . $event ] ?? 'no' ) ) {
			return;
		}
		$token = isset( $settings['token'] ) ? trim( (string) $settings['token'] ) : '';
		if ( '' === $token ) {
			return;
		}
		$sent = false;
		if ( 'yes' === ( $settings['notify_customer'] ?? 'yes' ) ) {
			$uid = (int) $order->get_customer_id();
			if ( $uid > 0 ) {
				$chat = (string) get_user_meta( $uid, self::META, true );
				if ( '' !== $chat && self::send( $token, $chat, self::customer_text( $order, $event ) ) ) {
					$sent = true;
				}
			}
		}
		if ( 'yes' === ( $settings['notify_admins'] ?? 'yes' ) ) {
			$users = get_users(
				array(
					'meta_key' => self::META,
					'fields'   => array( 'ID' ),
				)
			);
			foreach ( $users as $user ) {
				if ( ! user_can( $user->ID, 'manage_woocommerce' ) ) {
					continue;
				}
				$chat = (string) get_user_meta( $user->ID, self::META, true );
				if ( '' !== $chat && self::send( $token, $chat, self::admin_text( $order, $event ) ) ) {
					$sent = true;
				}
			}
		}
		if ( 'yes' === ( $settings['notify_group'] ?? 'yes' ) && ! empty( $settings['group_id'] ) ) {
			if ( self::send( $token, (string) $settings['group_id'], self::admin_text( $order, $event ) ) ) {
				$sent = true;
			}
		}
		if ( $sent ) {
			$order->update_meta_data( '_hub_tg_' . $event, 'yes' );
			$order->save();
		}
	}

	/**
	 * @param WC_Order $order Order.
	 * @param string   $event Event.
	 * @return string
	 */
	protected static function customer_text( $order, $event ) {
		$lines   = array();
		$lines[] = sprintf( __( 'Sipariş #%s', 'hub-entegrasyon' ), $order->get_order_number() );
		$lines[] = self::event_label( $event );
		$lines[] = wp_strip_all_tags( $order->get_formatted_order_total() );
		$track   = (string) $order->get_meta( '_hub_tracking' );
		if ( '' !== $track ) {
			$lines[] = sprintf( __( 'Takip: %s', 'hub-entegrasyon' ), $track );
		}
		return implode( "\n", $lines );
	}

	/**
	 * @param WC_Order $order Order.
	 * @param string   $event Event.
	 * @return string
	 */
	protected static function admin_text( $order, $event ) {
		$lines   = array();
		$lines[] = sprintf( __( 'Sipariş #%s', 'hub-entegrasyon' ), $order->get_order_number() );
		$lines[] = self::event_label( $event );
		$lines[] = trim( $order->get_formatted_billing_full_name() );
		$lines[] = $order->get_billing_phone();
		$lines[] = $order->get_billing_email();
		$lines[] = wp_strip_all_tags( $order->get_formatted_order_total() );
		foreach ( $order->get_items() as $item ) {
			$lines[] = '- ' . $item->get_name() . ' x' . $item->get_quantity();
		}
		$track = (string) $order->get_meta( '_hub_tracking' );
		if ( '' !== $track ) {
			$lines[] = sprintf( __( 'Takip: %s', 'hub-entegrasyon' ), $track );
		}
		return implode( "\n", $lines );
	}

	/**
	 * @param string $event Event.
	 * @return string
	 */
	protected static function event_label( $event ) {
		if ( 'shipped' === $event ) {
			return __( 'Kargoya verildi', 'hub-entegrasyon' );
		}
		if ( 'completed' === $event ) {
			return __( 'Tamamlandı', 'hub-entegrasyon' );
		}
		return __( 'Sipariş alındı', 'hub-entegrasyon' );
	}

	/**
	 * @param string $text Message text.
	 * @return int
	 */
	protected static function user_from_text( $text ) {
		$text = ltrim( $text, '/' );
		if ( 0 === strpos( $text, 'bagla ' ) ) {
			$text = trim( substr( $text, 6 ) );
		}
		$bits = explode( '.', $text, 2 );
		if ( 2 !== count( $bits ) ) {
			return 0;
		}
		$user_id = absint( $bits[0] );
		$expect  = self::command( $user_id );
		$given   = '/bagla ' . $text;
		if ( strlen( $expect ) !== strlen( $given ) || ! hash_equals( $expect, $given ) ) {
			return 0;
		}
		return $user_id;
	}

	/**
	 * @param string $text Message text.
	 * @return bool
	 */
	protected static function is_group_command( $text ) {
		// Signed for one manager: order notices carry customer names, phones and addresses.
		if ( ! preg_match( '/^\/grup(?:@\w+)?\s+(\d+)\.([a-f0-9]{16})$/', trim( $text ), $m ) ) {
			return false;
		}
		return hash_equals( self::group_command( (int) $m[1] ), '/grup ' . (int) $m[1] . '.' . $m[2] ) && user_can( (int) $m[1], 'manage_woocommerce' );
	}

	/**
	 * @param string $token Token.
	 * @param string $chat Chat id.
	 * @param string $text Text.
	 * @return bool
	 */
	protected static function send( $token, $chat, $text ) {
		$result = self::call(
			$token,
			'sendMessage',
			array(
				'chat_id' => $chat,
				'text'    => $text,
			)
		);
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( 'telegram', 'error', $result->get_error_message() );
			return false;
		}
		return true;
	}

	/**
	 * @param string $token Token.
	 * @param string $method Method.
	 * @param array  $body Body.
	 * @return array|WP_Error
	 */
	protected static function call( $token, $method, $body ) {
		$res = wp_remote_post(
			self::API . $token . '/' . $method,
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) || empty( $data['ok'] ) ) {
			$desc = ( is_array( $data ) && isset( $data['description'] ) ) ? (string) $data['description'] : __( 'Telegram isteği reddedildi.', 'hub-entegrasyon' );
			return new WP_Error( 'hub_telegram', $desc, array( 'status' => 400 ) );
		}
		return isset( $data['result'] ) && is_array( $data['result'] ) ? $data['result'] : array();
	}

	/**
	 * @return string
	 */
	protected static function hook_url() {
		return rest_url( 'hub/v1/telegram/webhook' );
	}

	/**
	 * @return string
	 */
	protected static function hook_secret() {
		return substr( hash_hmac( 'sha256', 'hub-telegram', wp_salt( 'auth' ) ), 0, 32 );
	}
}
