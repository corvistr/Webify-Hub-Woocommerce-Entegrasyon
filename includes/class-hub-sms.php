<?php
/**
 * Shared order SMS for every SMS provider.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_SMS
 */
class Hub_SMS {

	/**
	 * Paid or completed order.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $status Woo status without wc- prefix.
	 * @return void
	 */
	public static function on_status( $order, $status ) {
		if ( 'processing' === $status ) {
			self::broadcast( $order, 'processing' );
		} elseif ( 'completed' === $status ) {
			self::broadcast( $order, 'completed' );
		}
	}

	/**
	 * First time a tracking number is written.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function on_shipped( $order ) {
		self::broadcast( $order, 'shipped' );
	}

	/**
	 * @param WC_Order $order Order.
	 * @param string   $event processing|shipped|completed.
	 * @return void
	 */
	protected static function broadcast( $order, $event ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$phone = $order->get_billing_phone();
		if ( '' === $phone ) {
			$phone = $order->get_shipping_phone();
		}
		if ( '' === $phone ) {
			return;
		}

		foreach ( array( 'netgsm', 'vatansms', 'verimor', 'bulksms', 'mutlucell' ) as $id ) {
			if ( ! Hub_Settings::is_enabled( $id ) ) {
				continue;
			}
			$settings = Hub_Settings::get( $id );
			if ( 'processing' === $event && 'netgsm' === $id ) {
				require_once HUB_PATH . 'includes/api/class-hub-api-netgsm.php';
				Hub_API_Netgsm::maybe_verify( $order, $settings );
			}
			if ( 'yes' !== ( $settings[ 'notify_' . $event ] ?? 'no' ) ) {
				continue;
			}
			$meta = '_hub_sms_' . $id . '_' . $event;
			$tpl  = trim( (string) ( $settings[ 'tpl_' . $event ] ?? '' ) );
			if ( '' !== $tpl && ! $order->get_meta( $meta ) ) {
				$text = self::fill( $order, $tpl, $event );
				$sent = self::deliver( $id, $settings, $phone, $text, (string) $order->get_id() );
				if ( is_wp_error( $sent ) ) {
					Hub_Logger::add( $id, 'error', sprintf( __( 'Sipariş #%1$s SMS: %2$s', 'hub-entegrasyon' ), $order->get_id(), $sent->get_error_message() ) );
				} else {
					$order->update_meta_data( $meta, $sent );
					$order->save();
					$order->add_order_note(
						sprintf(
							/* translators: 1: provider, 2: event */
							__( '%1$s SMS kuyruğa alındı (%2$s).', 'hub-entegrasyon' ),
							self::label( $id ),
							self::event_label( $event )
						)
					);
				}
			}
			self::whatsapp( $id, $settings, $order, $event, $phone );
		}
	}

	/**
	 * Verimor utility template for the same event. Netgsm WhatsApp is OTP-only.
	 *
	 * @param string   $id Provider.
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @param string   $event Event.
	 * @param string   $phone Phone.
	 * @return void
	 */
	protected static function whatsapp( $id, $settings, $order, $event, $phone ) {
		if ( 'verimor' !== $id || empty( $settings['wa_key'] ) ) {
			return;
		}
		if ( $order->get_meta( '_hub_wa_verimor_' . $event ) ) {
			return;
		}
		$template = trim( (string) ( $settings[ 'wa_tpl_' . $event ] ?? '' ) );
		if ( '' === $template ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-verimor.php';
		$sent = Hub_API_Verimor::send_utility(
			$settings,
			$phone,
			$template,
			array(
				$order->get_order_number(),
				$order->get_formatted_billing_full_name(),
				wp_strip_all_tags( $order->get_formatted_order_total() ),
				(string) ( $order->get_meta( '_hub_tracking' ) ? $order->get_meta( '_hub_tracking' ) : '-' ),
			)
		);
		if ( is_wp_error( $sent ) ) {
			Hub_Logger::add( 'verimor', 'error', sprintf( __( 'Sipariş #%1$s WhatsApp: %2$s', 'hub-entegrasyon' ), $order->get_id(), $sent->get_error_message() ) );
			return;
		}
		$order->update_meta_data( '_hub_wa_verimor_' . $event, $sent );
		$order->save();
		$order->add_order_note( __( 'Verimor WhatsApp şablonu kuyruğa alındı.', 'hub-entegrasyon' ) );
	}

	/**
	 * Send a plain SMS via the first enabled provider.
	 *
	 * @param string $phone Phone.
	 * @param string $text Message.
	 * @param string $ref Reference.
	 * @return string|WP_Error Job id or provider error.
	 */
	public static function send_text( $phone, $text, $ref = 'hub' ) {
		$last = new WP_Error( 'hub_sms', __( 'Aktif SMS sağlayıcısı yok.', 'hub-entegrasyon' ) );
		foreach ( self::providers() as $row ) {
			$id       = $row['id'];
			$settings = Hub_Settings::get( $id );
			$sent     = self::deliver( $id, $settings, $phone, $text, $ref );
			if ( ! is_wp_error( $sent ) ) {
				return $sent;
			}
			$last = $sent;
		}
		return $last;
	}

	/**
	 * @param string $id Provider.
	 * @param array  $settings Settings.
	 * @param string $phone Phone.
	 * @param string $text Message.
	 * @param string $ref Reference.
	 * @return string|WP_Error Job id.
	 */
	protected static function deliver( $id, $settings, $phone, $text, $ref ) {
		if ( 'netgsm' === $id ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-netgsm.php';
			$sent = Hub_API_Netgsm::send( $settings, array( array( 'no' => $phone, 'msg' => $text ) ), $ref );
			return is_wp_error( $sent ) ? $sent : (string) $sent['jobid'];
		}
		if ( 'vatansms' === $id ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-vatansms.php';
			return Hub_API_Vatansms::send( $settings, $phone, $text );
		}
		if ( 'bulksms' === $id ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-bulksms.php';
			return Hub_API_Bulksms::send( $settings, $phone, $text, $ref );
		}
		if ( 'mutlucell' === $id ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-mutlucell.php';
			return Hub_API_Mutlucell::send( $settings, $phone, $text );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-verimor.php';
		return Hub_API_Verimor::send( $settings, $phone, $text, $ref );
	}

	/**
	 * @param WC_Order $order Order.
	 * @param string   $tpl Template.
	 * @param string   $event Event.
	 * @return string
	 */
	public static function fill( $order, $tpl, $event ) {
		$status = 'shipped' === $event ? __( 'Kargoya verildi', 'hub-entegrasyon' ) : wc_get_order_status_name( $event );
		return strtr(
			$tpl,
			array(
				'{order}'    => $order->get_order_number(),
				'{name}'     => $order->get_formatted_billing_full_name(),
				'{total}'    => wp_strip_all_tags( $order->get_formatted_order_total() ),
				'{status}'   => $status,
				'{tracking}' => (string) $order->get_meta( '_hub_tracking' ),
				'{carrier}'  => strtoupper( (string) $order->get_meta( '_hub_carrier' ) ),
			)
		);
	}

	/**
	 * Enabled SMS cards.
	 *
	 * @return array<int,array{id:string,name:string}>
	 */
	public static function providers() {
		$out = array();
		foreach ( array( 'netgsm' => 'Netgsm', 'vatansms' => 'VatanSMS', 'verimor' => 'Verimor', 'bulksms' => 'BulkSMS', 'mutlucell' => 'Mutlucell' ) as $id => $name ) {
			if ( Hub_Settings::is_enabled( $id ) ) {
				$out[] = array(
					'id'   => $id,
					'name' => $name,
				);
			}
		}
		return $out;
	}

	/**
	 * Unique billing phones from paid or completed orders.
	 *
	 * @param int $days 0 means every order.
	 * @return array<int,string>
	 */
	public static function audience( $days ) {
		$seen  = array();
		$page  = 1;
		$days  = absint( $days );
		$after = $days > 0 ? '>' . ( time() - ( $days * DAY_IN_SECONDS ) ) : '';
		do {
			$args = array(
				'limit'  => 200,
				'page'   => $page,
				'status' => array( 'processing', 'completed', 'on-hold' ),
			);
			if ( '' !== $after ) {
				$args['date_created'] = $after;
			}
			$orders = wc_get_orders( $args );
			if ( ! is_array( $orders ) ) {
				break;
			}
			foreach ( $orders as $order ) {
				if ( ! $order instanceof WC_Order ) {
					continue;
				}
				$phone = $order->get_billing_phone();
				if ( '' === $phone ) {
					$phone = $order->get_shipping_phone();
				}
				$key = self::key( $phone );
				if ( '' !== $key ) {
					$seen[ $key ] = $phone;
				}
			}
			++$page;
		} while ( 200 === count( $orders ) && $page <= 40 );
		return array_values( $seen );
	}

	/**
	 * Same marketing text to the audience, in batches of 100.
	 *
	 * @param string $id Provider.
	 * @param string $message Message.
	 * @param int    $days Audience window.
	 * @param bool   $commercial İYS commercial send.
	 * @return array|WP_Error
	 */
	public static function blast( $id, $message, $days, $commercial ) {
		if ( ! in_array( $id, array( 'netgsm', 'vatansms', 'verimor', 'bulksms', 'mutlucell' ), true ) || ! Hub_Settings::is_enabled( $id ) ) {
			return new WP_Error( 'hub_sms', __( 'Açık bir SMS kartı seçin.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$message = trim( wp_strip_all_tags( (string) $message ) );
		$len     = function_exists( 'mb_strlen' ) ? mb_strlen( $message, 'UTF-8' ) : strlen( $message );
		if ( $len < 2 || $len > 900 ) {
			return new WP_Error( 'hub_sms', __( 'Mesaj 2 ile 900 karakter arasında olmalı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$phones = self::audience( $days );
		if ( ! $phones ) {
			return new WP_Error( 'hub_sms', __( 'Telefonu olan müşteri bulunamadı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$settings = Hub_Settings::get( $id );
		if ( $commercial ) {
			$settings['iysfilter']            = '11';
			$settings['message_content_type'] = 'ticari';
			$settings['commercial']           = 'ticari';
		} else {
			$settings['iysfilter']            = '0';
			$settings['message_content_type'] = 'bilgi';
			$settings['commercial']           = 'bilgi';
		}
		$sent = 0;
		foreach ( array_chunk( $phones, 100 ) as $chunk ) {
			$result = self::deliver_many( $id, $settings, $chunk, $message );
			if ( is_wp_error( $result ) ) {
				if ( $sent > 0 ) {
					return new WP_Error(
						'hub_sms',
						sprintf(
							/* translators: 1: sent count, 2: error */
							__( '%1$d numaraya gitti, sonra durdu: %2$s', 'hub-entegrasyon' ),
							$sent,
							$result->get_error_message()
						),
						array( 'status' => 400 )
					);
				}
				return $result;
			}
			$sent += count( $chunk );
		}
		Hub_Logger::add( $id, 'success', sprintf( __( 'Toplu SMS: %d numara', 'hub-entegrasyon' ), $sent ) );
		return array(
			'sent'    => $sent,
			'message' => sprintf(
				/* translators: %d: recipient count */
				__( '%d numaraya kuyruğa alındı.', 'hub-entegrasyon' ),
				$sent
			),
		);
	}

	/**
	 * @param string            $id Provider.
	 * @param array             $settings Settings.
	 * @param array<int,string> $phones Phones.
	 * @param string            $text Message.
	 * @return string|WP_Error
	 */
	protected static function deliver_many( $id, $settings, $phones, $text ) {
		if ( 'netgsm' === $id ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-netgsm.php';
			$rows = array();
			foreach ( $phones as $phone ) {
				$rows[] = array(
					'no'  => $phone,
					'msg' => $text,
				);
			}
			$sent = Hub_API_Netgsm::send( $settings, $rows, 'hub-blast' );
			return is_wp_error( $sent ) ? $sent : (string) $sent['jobid'];
		}
		if ( 'vatansms' === $id ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-vatansms.php';
			return Hub_API_Vatansms::send_many( $settings, $phones, $text );
		}
		if ( 'bulksms' === $id ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-bulksms.php';
			return Hub_API_Bulksms::send_many( $settings, $phones, $text );
		}
		if ( 'mutlucell' === $id ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-mutlucell.php';
			return Hub_API_Mutlucell::send_many( $settings, $phones, $text );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-verimor.php';
		return Hub_API_Verimor::send_many( $settings, $phones, $text );
	}

	/**
	 * Last 10 digits, Turkish mobiles only.
	 *
	 * @param string $raw Raw phone.
	 * @return string
	 */
	protected static function key( $raw ) {
		$digits = preg_replace( '/\D+/', '', (string) $raw );
		if ( strlen( $digits ) >= 10 ) {
			$tail = substr( $digits, -10 );
			if ( '5' === substr( $tail, 0, 1 ) ) {
				return $tail;
			}
		}
		return '';
	}

	/**
	 * @param string $id Provider.
	 * @return string
	 */
	protected static function label( $id ) {
		if ( 'vatansms' === $id ) {
			return 'VatanSMS';
		}
		if ( 'verimor' === $id ) {
			return 'Verimor';
		}
		if ( 'bulksms' === $id ) {
			return 'BulkSMS';
		}
		if ( 'mutlucell' === $id ) {
			return 'Mutlucell';
		}
		return 'Netgsm';
	}

	/**
	 * @param string $event Event.
	 * @return string
	 */
	protected static function event_label( $event ) {
		if ( 'shipped' === $event ) {
			return __( 'kargo', 'hub-entegrasyon' );
		}
		if ( 'completed' === $event ) {
			return __( 'tamamlandı', 'hub-entegrasyon' );
		}
		return __( 'sipariş alındı', 'hub-entegrasyon' );
	}
}
