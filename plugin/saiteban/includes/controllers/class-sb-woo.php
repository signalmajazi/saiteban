<?php
/**
 * ماژول ووکامرس.
 *
 * @package Siteban
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * کنترلر فروشگاه.
 */
class SB_Woo {

	/**
	 * خلاصه فروش.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function summary( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		return rest_ensure_response( self::summary_data() );
	}

	/**
	 * داده خلاصه.
	 *
	 * @return array
	 */
	public static function summary_data() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return null;
		}

		$tz    = wp_timezone();
		$now   = new DateTimeImmutable( 'now', $tz );
		$today = $now->setTime( 0, 0, 0 );

		$periods = array(
			'today'     => $today,
			'yesterday' => $today->modify( '-1 day' ),
			'week'      => $today->modify( '-6 days' ),
			'month'     => $today->modify( '-29 days' ),
		);

		$revenue = array();
		$counts  = array();

		foreach ( $periods as $key => $start ) {
			$end = 'yesterday' === $key ? $today : $now->modify( '+1 minute' );

			$result = self::revenue_between( $start->getTimestamp(), $end->getTimestamp() );

			$revenue[ $key ] = $result['total'];
			$counts[ $key ]  = $result['count'];
		}

		$pending = self::count_orders( array( 'processing', 'on-hold' ) );

		return array(
			'currency'   => get_woocommerce_currency(),
			'symbol'     => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'revenue'    => $revenue,
			'orders'     => $counts,
			'pending'    => $pending,
			'low_stock'  => self::low_stock(),
			'top'        => self::top_products( 5 ),
			'chart'      => self::daily_chart( 7 ),
		);
	}

	/**
	 * جمع فروش در بازه.
	 *
	 * @param int $from شروع.
	 * @param int $to   پایان.
	 * @return array{total:float,count:int,truncated:bool}
	 */
	private static function revenue_between( $from, $to ) {
		$orders = wc_get_orders(
			array(
				'limit'        => 500,
				'status'       => array( 'processing', 'completed' ),
				'date_created' => $from . '...' . $to,
				'orderby'      => 'date',
				'order'        => 'DESC',
				'return'       => 'objects',
			)
		);

		$total = 0.0;
		foreach ( $orders as $order ) {
			$total += (float) $order->get_total();
		}

		return array(
			'total'  => round( $total, 2 ),
			'count'  => count( $orders ),
			'truncated' => count( $orders ) >= 500,
		);
	}

	/**
	 * شمارش سفارش‌ها با وضعیت.
	 *
	 * @param array $statuses وضعیت‌ها.
	 * @return int
	 */
	private static function count_orders( array $statuses ) {
		$result = wc_get_orders(
			array(
				'limit'    => 1,
				'status'   => $statuses,
				'paginate' => true,
				'return'   => 'objects',
			)
		);

		return isset( $result->total ) ? (int) $result->total : 0;
	}

	/**
	 * نمودار روزانه.
	 *
	 * @param int $days تعداد روز.
	 * @return array
	 */
	private static function daily_chart( $days = 7 ) {
		$tz    = wp_timezone();
		$now   = new DateTimeImmutable( 'now', $tz );
		$out   = array();

		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$start = $now->modify( "-{$i} days" )->setTime( 0, 0, 0 );
			$end   = $start->modify( '+1 day' );

			$result = self::revenue_between( $start->getTimestamp(), $end->getTimestamp() );

			$out[] = array(
				'date'    => $start->format( 'Y-m-d' ),
				'label'   => wp_date( 'j M', $start->getTimestamp() ),
				'total'   => $result['total'],
				'orders'  => $result['count'],
			);
		}

		return $out;
	}

	/**
	 * محصولات کم‌موجود.
	 *
	 * @return array
	 */
	private static function low_stock() {
		$products = wc_get_products(
			array(
				'limit'        => 5,
				'status'       => 'publish',
				'stock_status' => 'lowstock',
				'orderby'      => 'title',
				'order'        => 'ASC',
			)
		);

		$out = array();
		foreach ( $products as $product ) {
			$out[] = array(
				'id'    => $product->get_id(),
				'name'  => $product->get_name(),
				'stock' => (int) $product->get_stock_quantity(),
			);
		}

		return $out;
	}

	/**
	 * پرفروش‌ها.
	 *
	 * @param int $limit تعداد.
	 * @return array
	 */
	private static function top_products( $limit = 5 ) {
		$orders = wc_get_orders(
			array(
				'limit'        => 100,
				'status'       => array( 'processing', 'completed' ),
				'date_created' => '>=' . ( time() - 30 * DAY_IN_SECONDS ),
				'return'       => 'objects',
			)
		);

		$tally = array();

		foreach ( $orders as $order ) {
			foreach ( $order->get_items() as $item ) {
				$id = (int) $item->get_product_id();
				if ( ! $id ) {
					continue;
				}
				if ( ! isset( $tally[ $id ] ) ) {
					$tally[ $id ] = array(
						'id'    => $id,
						'name'  => $item->get_name(),
						'qty'   => 0,
						'total' => 0.0,
					);
				}
				$tally[ $id ]['qty']   += (int) $item->get_quantity();
				$tally[ $id ]['total'] += (float) $item->get_total();
			}
		}

		uasort(
			$tally,
			static function ( $a, $b ) {
				return $b['qty'] <=> $a['qty'];
			}
		);

		return array_slice( array_values( $tally ), 0, $limit );
	}

	/**
	 * لیست سفارش‌ها.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function orders( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$paging = SB_REST::pagination( $request, 20, 50 );
		$status = (string) $request->get_param( 'status' );

		$args = array(
			'limit'   => $paging['per_page'],
			'page'    => $paging['page'],
			'paginate'=> true,
			'orderby' => 'date',
			'order'   => 'DESC',
			'return'  => 'objects',
		);

		if ( '' !== $status && 'all' !== $status ) {
			$args['status'] = array( str_replace( 'wc-', '', $status ) );
		} else {
			$args['status'] = array_keys( wc_get_order_statuses() );
			$args['status'] = array_map(
				static function ( $key ) {
					return str_replace( 'wc-', '', $key );
				},
				$args['status']
			);
		}

		$search = (string) $request->get_param( 'search' );
		if ( '' !== $search ) {
			$args['s'] = sanitize_text_field( $search );
		}

		$result = wc_get_orders( $args );
		$items  = array();

		foreach ( $result->orders as $order ) {
			$items[] = self::shape_order( $order );
		}

		return rest_ensure_response(
			array(
				'items'    => $items,
				'total'    => (int) $result->total,
				'pages'    => (int) $result->max_num_pages,
				'page'     => $paging['page'],
				'per_page' => $paging['per_page'],
				'statuses' => self::status_list(),
			)
		);
	}

	/**
	 * لیست وضعیت‌ها.
	 *
	 * @return array
	 */
	private static function status_list() {
		$out = array();

		foreach ( wc_get_order_statuses() as $key => $label ) {
			$out[] = array(
				'slug'  => str_replace( 'wc-', '', $key ),
				'label' => $label,
			);
		}

		return $out;
	}

	/**
	 * یک سفارش.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function order( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$order = wc_get_order( (int) $request->get_param( 'id' ) );

		if ( ! $order ) {
			return SB_Auth::error( 'sb_not_found', 'سفارش یافت نشد.', 404 );
		}

		$data          = self::shape_order( $order, true );
		$data['statuses'] = self::status_list();

		return rest_ensure_response( $data );
	}

	/**
	 * تغییر وضعیت سفارش.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function order_status( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$order = wc_get_order( (int) $request->get_param( 'id' ) );

		if ( ! $order ) {
			return SB_Auth::error( 'sb_not_found', 'سفارش یافت نشد.', 404 );
		}

		$status = str_replace( 'wc-', '', sanitize_key( (string) $request->get_param( 'status' ) ) );
		$valid  = array_map(
			static function ( $key ) {
				return str_replace( 'wc-', '', $key );
			},
			array_keys( wc_get_order_statuses() )
		);

		if ( ! in_array( $status, $valid, true ) ) {
			return SB_Auth::error( 'sb_bad_status', 'وضعیت نامعتبر است.', 400 );
		}

		$note   = sanitize_text_field( (string) $request->get_param( 'note' ) );
		$notify = filter_var( $request->get_param( 'notify' ), FILTER_VALIDATE_BOOLEAN );

		$order->update_status( $status, $note, $notify );

		SB_Activity::log( 'order_status', 'order', $order->get_id(), sprintf( 'سفارش #%s → %s', $order->get_order_number(), $status ) );

		return rest_ensure_response(
			array(
				'ok'    => true,
				'order' => self::shape_order( wc_get_order( $order->get_id() ), true ),
			)
		);
	}

	/**
	 * ثبت کد رهگیری.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function order_tracking( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$order = wc_get_order( (int) $request->get_param( 'id' ) );

		if ( ! $order ) {
			return SB_Auth::error( 'sb_not_found', 'سفارش یافت نشد.', 404 );
		}

		$code     = sanitize_text_field( (string) $request->get_param( 'tracking_code' ) );
		$provider = sanitize_text_field( (string) $request->get_param( 'provider' ) );

		if ( '' === $code ) {
			return SB_Auth::error( 'sb_missing', 'کد رهگیری را وارد کنید.', 400 );
		}

		$order->update_meta_data( '_saiteban_tracking_code', $code );
		if ( '' !== $provider ) {
			$order->update_meta_data( '_saiteban_tracking_provider', $provider );
		}
		$order->save();

		$order->add_order_note( sprintf( 'کد رهگیری %s%s از اپ ثبت شد.', $code, $provider ? ' (' . $provider . ')' : '' ) );

		SB_Activity::log( 'order_tracking', 'order', $order->get_id(), 'کد رهگیری ثبت شد: ' . $code );

		return rest_ensure_response(
			array(
				'ok'       => true,
				'tracking' => array(
					'code'     => $code,
					'provider' => $provider,
				),
			)
		);
	}

	/**
	 * لیست محصولات.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function products( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$paging = SB_REST::pagination( $request, 20, 50 );

		$status = (string) $request->get_param( 'status' );
		$statuses = array( 'publish', 'draft', 'pending', 'private' );

		$args = array(
			'limit'    => $paging['per_page'],
			'page'     => $paging['page'],
			'paginate' => true,
			'status'   => 'any' === $status ? $statuses : ( in_array( $status, $statuses, true ) ? $status : 'publish' ),
			'orderby'  => 'date',
			'order'    => 'DESC',
			'return'   => 'objects',
		);

		$category = (int) $request->get_param( 'category' );
		if ( $category > 0 ) {
			$args['category'] = array( get_term( $category, 'product_cat' ) ? get_term( $category, 'product_cat' )->slug : '' );
			$args['category'] = array_filter( $args['category'] );
		}

		$featured = $request->get_param( 'featured' );
		if ( null !== $featured && '' !== $featured && filter_var( $featured, FILTER_VALIDATE_BOOLEAN ) ) {
			$args['featured'] = true;
		}

		$search = (string) $request->get_param( 'search' );
		if ( '' !== $search ) {
			$args['search'] = '*' . sanitize_text_field( $search ) . '*';
		}

		$stock = (string) $request->get_param( 'stock_status' );
		if ( in_array( $stock, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
			$args['stock_status'] = $stock;
		}

		$result = wc_get_products( $args );
		$items  = array();

		foreach ( $result->products as $product ) {
			$items[] = self::shape_product( $product );
		}

		return rest_ensure_response(
			array(
				'items'    => $items,
				'total'    => (int) $result->total,
				'pages'    => (int) $result->max_num_pages,
				'page'     => $paging['page'],
				'per_page' => $paging['per_page'],
			)
		);
	}

	/**
	 * یک محصول.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function product( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$product = wc_get_product( (int) $request->get_param( 'id' ) );

		if ( ! $product ) {
			return SB_Auth::error( 'sb_not_found', 'محصول یافت نشد.', 404 );
		}

		if ( $product->is_type( 'variation' ) ) {
			$product = wc_get_product( $product->get_parent_id() );
		}

		return rest_ensure_response( self::shape_product( $product, true ) );
	}

	/**
	 * ساخت محصول ساده.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function product_create( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$name = sanitize_text_field( (string) $request->get_param( 'name' ) );

		if ( '' === $name ) {
			return SB_Auth::error( 'sb_missing', 'نام محصول لازم است.', 400 );
		}

		$product = new WC_Product_Simple();
		self::apply_product_params( $product, $request );

		$product_id = $product->save();

		SB_Activity::log( 'product_created', 'product', $product_id, 'محصول ساخته شد: ' . $name );

		return rest_ensure_response( self::shape_product( wc_get_product( $product_id ), true ) );
	}

	/**
	 * تغییر موجودی.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function product_stock( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$product = wc_get_product( (int) $request->get_param( 'id' ) );

		if ( ! $product ) {
			return SB_Auth::error( 'sb_not_found', 'محصول یافت نشد.', 404 );
		}

		if ( $product->is_type( 'variable' ) ) {
			return SB_Auth::error( 'sb_variable', 'برای محصول متغیر، موجودی هر تنوع باید جداگانه تنظیم شود.', 400 );
		}

		$product->set_manage_stock( true );
		$product->set_stock_quantity( (int) $request->get_param( 'stock' ) );
		$product->save();

		SB_Activity::log( 'product_stock', 'product', $product->get_id(), sprintf( 'موجودی «%s» → %d', $product->get_name(), (int) $request->get_param( 'stock' ) ) );

		return rest_ensure_response( array( 'ok' => true, 'product' => self::shape_product( $product ) ) );
	}

	/**
	 * تغییر قیمت.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function product_price( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$product = wc_get_product( (int) $request->get_param( 'id' ) );

		if ( ! $product ) {
			return SB_Auth::error( 'sb_not_found', 'محصول یافت نشد.', 404 );
		}

		if ( $product->is_type( 'variable' ) ) {
			return SB_Auth::error( 'sb_variable', 'برای محصول متغیر، قیمت هر تنوع باید جداگانه تنظیم شود.', 400 );
		}

		if ( $request->has_param( 'regular_price' ) ) {
			$product->set_regular_price( wc_format_decimal( (string) $request->get_param( 'regular_price' ) ) );
		}

		if ( $request->has_param( 'sale_price' ) ) {
			$sale = (string) $request->get_param( 'sale_price' );
			$product->set_sale_price( '' === $sale ? '' : wc_format_decimal( $sale ) );
		}

		$product->save();

		SB_Activity::log( 'product_price', 'product', $product->get_id(), 'قیمت «' . $product->get_name() . '» تغییر کرد' );

		return rest_ensure_response( array( 'ok' => true, 'product' => self::shape_product( $product ) ) );
	}

	/**
	 * شکل سفارش.
	 *
	 * @param WC_Order $order سفارش.
	 * @param bool     $full  کامل.
	 * @return array
	 */
	private static function shape_order( $order, $full = false ) {
		$items = array();

		if ( $full ) {
			foreach ( $order->get_items() as $item ) {
				$items[] = array(
					'name'     => $item->get_name(),
					'qty'      => (int) $item->get_quantity(),
					'total'    => (float) $item->get_total(),
					'product_id' => (int) $item->get_product_id(),
				);
			}
		}

		$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

		$data = array(
			'id'         => (int) $order->get_id(),
			'number'     => $order->get_order_number(),
			'status'     => 'wc-' === substr( (string) $order->get_status(), 0, 3 ) ? substr( $order->get_status(), 3 ) : $order->get_status(),
			'status_label' => wc_get_order_status_name( $order->get_status() ),
			'customer'   => '' !== $name ? $name : $order->get_billing_email(),
			'email'      => $order->get_billing_email(),
			'phone'      => $order->get_billing_phone(),
			'total'      => (float) $order->get_total(),
			'currency'   => $order->get_currency(),
			'date'       => $order->get_date_created() ? $order->get_date_created()->format( 'c' ) : '',
			'payment'    => $order->get_payment_method_title(),
			'items_count'=> $order->get_item_count(),
			'tracking'   => (string) $order->get_meta( '_saiteban_tracking_code' ),
			'needs_action' => in_array( $order->get_status(), array( 'processing', 'on-hold', 'pending' ), true ),
		);

		if ( $full ) {
			$data['items']    = $items;
			$data['subtotal'] = (float) $order->get_subtotal();
			$data['shipping'] = (float) $order->get_shipping_total();
			$data['discount'] = (float) $order->get_discount_total();
			$data['tax']      = (float) $order->get_total_tax();
			$data['address']  = trim(
				implode(
					'، ',
					array_filter(
						array(
							$order->get_billing_state(),
							$order->get_billing_city(),
							$order->get_billing_address_1(),
							$order->get_billing_address_2(),
						)
					)
				)
			);
			$data['postcode'] = $order->get_billing_postcode();
			$data['note']     = $order->get_customer_note();
			$data['notes']    = array();

			$notes = wc_get_order_notes( array( 'order_id' => $order->get_id(), 'limit' => 8 ) );
			foreach ( $notes as $note ) {
				$data['notes'][] = array(
					'text' => wp_strip_all_tags( $note->content ),
					'date' => $note->date_created ? $note->date_created->format( 'c' ) : '',
					'by'   => $note->added_by,
					'system' => empty( $note->customer_note ),
				);
			}
		}

		return $data;
	}

	/**
	 * شکل محصول.
	 *
	 * @param WC_Product $product محصول.
	 * @param bool       $full    کامل.
	 * @return array
	 */
	private static function shape_product( $product, $full = false ) {
		if ( ! $product instanceof WC_Product ) {
			return array();
		}

		$image_id  = (int) $product->get_image_id();
		$image     = $image_id ? wp_get_attachment_image_url( $image_id, 'medium' ) : '';
		$cats      = array();

		foreach ( (array) wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'names' ) ) as $name ) {
			if ( is_string( $name ) ) {
				$cats[] = $name;
			}
		}

		$cat_terms = wp_get_post_terms( $product->get_id(), 'product_cat' );
		$categories = array();

		if ( ! is_wp_error( $cat_terms ) ) {
			foreach ( $cat_terms as $term ) {
				$categories[] = array(
					'id'   => (int) $term->term_id,
					'name' => $term->name,
					'slug' => $term->slug,
				);
			}
		}

		$tag_names  = wp_get_post_terms( $product->get_id(), 'product_tag', array( 'fields' => 'names' ) );
		$gallery    = array();

		if ( $full ) {
			foreach ( (array) $product->get_gallery_image_ids() as $gid ) {
				$gallery[] = array(
					'id'  => (int) $gid,
					'url' => wp_get_attachment_image_url( $gid, 'medium' ),
				);
			}
		}

		$data = array(
			'id'             => $product->get_id(),
			'name'           => $product->get_name(),
			'status'         => $product->get_status(),
			'featured'       => (bool) $product->get_featured(),
			'date'           => $product->get_date_created() ? $product->get_date_created()->format( 'c' ) : '',
			'sku'            => $product->get_sku(),
			'type'           => $product->get_type(),
			'price'          => (float) $product->get_price(),
			'regular_price'  => (float) $product->get_regular_price(),
			'sale_price'     => '' === $product->get_sale_price() ? null : (float) $product->get_sale_price(),
			'stock'          => null === $product->get_stock_quantity() ? null : (int) $product->get_stock_quantity(),
			'stock_status'   => $product->get_stock_status(),
			'manage_stock'   => (bool) $product->get_manage_stock(),
			'image'          => $image,
			'permalink'      => get_permalink( $product->get_id() ),
			'categories'     => $cats,
			'category_list'  => $categories,
			'tags'           => is_wp_error( $tag_names ) ? array() : array_values( $tag_names ),
			'total_sales'    => (int) $product->get_total_sales(),
			'virtual'        => (bool) $product->get_virtual(),
			'downloadable'   => (bool) $product->get_downloadable(),
			'can_edit'       => ! $product->is_type( 'variation' ),
			'variations'     => $product->is_type( 'variable' ) ? count( $product->get_children() ) : 0,
		);

		if ( $full ) {
			$data['description'] = $product->get_description();
			$data['short_description'] = $product->get_short_description();
			$data['weight']      = $product->get_weight();
			$data['dimensions']  = array(
				'length' => $product->get_length(),
				'width'  => $product->get_width(),
				'height' => $product->get_height(),
			);
			$data['gallery']       = $gallery;
			$data['stock_status']  = $product->get_stock_status();
			$data['backorders']    = $product->get_backorders();
			$data['image_id']      = $image_id;
			$data['low_stock_amount'] = $product->get_low_stock_amount();
			$data['image_full']    = $image_id ? wp_get_attachment_image_url( $image_id, 'large' ) : '';

			// فایل‌های دانلودی محصول.
			$downloads = array();

			foreach ( (array) $product->get_downloads() as $download ) {
				if ( ! is_object( $download ) ) {
					continue;
				}

				$downloads[] = array(
					'id'   => (string) $download->get_id(),
					'name' => (string) $download->get_name(),
					'file' => (string) $download->get_file(),
				);
			}

			$data['downloads']        = $downloads;
			$data['download_limit']   = (int) $product->get_download_limit();
			$data['download_expiry']  = (int) $product->get_download_expiry();
			$data['product_url']      = method_exists( $product, 'get_product_url' ) ? (string) $product->get_product_url() : '';
			$data['button_text']      = method_exists( $product, 'get_button_text' ) ? (string) $product->get_button_text() : '';
			$data['tax_status']       = $product->get_tax_status();
			$data['tax_class']        = $product->get_tax_class();
			$data['catalog_visibility'] = $product->get_catalog_visibility();
			$data['menu_order']       = (int) $product->get_menu_order();
			$data['sold_individually'] = (bool) $product->get_sold_individually();
			$data['reviews_allowed']  = (bool) $product->get_reviews_allowed();
			$data['purchase_note']    = $product->get_purchase_note();
			$data['shipping_class_id'] = (int) $product->get_shipping_class_id();
			$data['shipping_class']   = $product->get_shipping_class();
			$data['upsell_ids']       = array_map( 'intval', (array) $product->get_upsell_ids() );
			$data['cross_sell_ids']   = array_map( 'intval', (array) $product->get_cross_sell_ids() );
			$data['sale_from']        = $product->get_date_on_sale_from() ? $product->get_date_on_sale_from()->getTimestamp() : null;
			$data['sale_to']          = $product->get_date_on_sale_to() ? $product->get_date_on_sale_to()->getTimestamp() : null;
			$data['type_label']       = $product->get_type() === 'external' ? 'خارجی' : ( $product->get_type() === 'variable' ? 'متغیر' : ( $product->get_type() === 'grouped' ? 'گروهی' : 'ساده' ) );
			$data['attributes']    = array();
			foreach ( $product->get_attributes() as $attribute ) {
				$data['attributes'][] = array(
					'name'    => wc_attribute_label( $attribute->get_name() ),
					'values'  => $attribute->is_taxonomy() ? wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) ) : $attribute->get_options(),
					'visible' => (bool) $attribute->get_visible(),
					'variation' => (bool) $attribute->get_variation(),
				);
			}
		}

		return $data;
	}

	/**
	 * اعمال پارامترهای محصول روی شیء محصول.
	 *
	 * @param WC_Product      $product محصول.
	 * @param WP_REST_Request $request درخواست.
	 * @return true|WP_Error
	 */
	private static function apply_product_params( $product, $request ) {
		if ( $request->has_param( 'name' ) ) {
			$name = sanitize_text_field( (string) $request->get_param( 'name' ) );
			if ( '' === $name ) {
				return SB_Auth::error( 'sb_missing', 'نام محصول لازم است.', 400 );
			}
			$product->set_name( $name );
		}

		if ( $request->has_param( 'status' ) ) {
			$status = sanitize_key( (string) $request->get_param( 'status' ) );
			if ( in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ) {
				$product->set_status( $status );
			}
		}

		if ( $request->has_param( 'featured' ) ) {
			$product->set_featured( filter_var( $request->get_param( 'featured' ), FILTER_VALIDATE_BOOLEAN ) );
		}

		if ( $request->has_param( 'regular_price' ) ) {
			$price = (string) $request->get_param( 'regular_price' );
			$product->set_regular_price( '' === $price ? '' : wc_format_decimal( $price ) );
		}

		if ( $request->has_param( 'sale_price' ) ) {
			$sale = (string) $request->get_param( 'sale_price' );
			$product->set_sale_price( '' === $sale ? '' : wc_format_decimal( $sale ) );
		}

		if ( $request->has_param( 'sku' ) ) {
			$sku = sanitize_text_field( (string) $request->get_param( 'sku' ) );
			try {
				$product->set_sku( $sku );
			} catch ( Exception $error ) {
				return SB_Auth::error( 'sb_bad_sku', 'این کد SKU قبلاً استفاده شده است.', 400 );
			}
		}

		if ( $request->has_param( 'description' ) ) {
			$product->set_description( wp_kses_post( (string) $request->get_param( 'description' ) ) );
		}

		if ( $request->has_param( 'short_description' ) ) {
			$product->set_short_description( wp_kses_post( (string) $request->get_param( 'short_description' ) ) );
		}

		if ( $request->has_param( 'virtual' ) ) {
			$product->set_virtual( filter_var( $request->get_param( 'virtual' ), FILTER_VALIDATE_BOOLEAN ) );
		}

		if ( $request->has_param( 'downloadable' ) ) {
			$product->set_downloadable( filter_var( $request->get_param( 'downloadable' ), FILTER_VALIDATE_BOOLEAN ) );
		}

		// لینک محصول و متن دکمه (مثل محصولات خارجی/وابسته).
		if ( $request->has_param( 'product_url' ) && method_exists( $product, 'set_product_url' ) ) {
			$product_url = trim( (string) $request->get_param( 'product_url' ) );
			$product->set_product_url( '' === $product_url ? '' : esc_url_raw( $product_url ) );
		}

		if ( $request->has_param( 'button_text' ) && method_exists( $product, 'set_button_text' ) ) {
			$product->set_button_text( sanitize_text_field( (string) $request->get_param( 'button_text' ) ) );
		}

		// فایل‌های دانلودی محصول.
		if ( $request->has_param( 'downloads' ) ) {
			$raw   = $request->get_param( 'downloads' );
			$files = array();

			if ( is_string( $raw ) ) {
				$decoded = json_decode( $raw, true );
				$raw     = is_array( $decoded ) ? $decoded : preg_split( '/[\r\n]+/', $raw );
			}

			if ( is_array( $raw ) ) {
				foreach ( $raw as $row ) {
					$file = '';
					$name = '';
					$id   = '';

					if ( is_string( $row ) ) {
						$file = trim( $row );
					} elseif ( is_array( $row ) ) {
						$file = trim( (string) ( $row['file'] ?? ( $row['url'] ?? '' ) ) );
						$name = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
						$id   = sanitize_key( (string) ( $row['id'] ?? '' ) );
					}

					if ( '' === $file ) {
						continue;
					}

					$file = wc_clean( $file );

					if ( preg_match( '/^https?:\/\//i', $file ) ) {
						$file = esc_url_raw( $file );
					}

					if ( '' === $file ) {
						continue;
					}

					try {
						$download = new WC_Product_Download();
						$download->set_id( '' !== $id ? $id : wp_generate_uuid4() );

						if ( '' === $name && function_exists( 'wc_get_filename_from_url' ) ) {
							$name = wc_get_filename_from_url( $file );
						}

						$download->set_name( '' !== $name ? $name : 'فایل دانلودی' );
						$download->set_file( $file );
						$files[] = $download;
					} catch ( Exception $error ) {
						// فایل نامعتبر رد می‌شود؛ بقیه ذخیره می‌شوند.
						continue;
					}
				}
			}

			$product->set_downloads( $files );
		}

		if ( $request->has_param( 'download_limit' ) ) {
			$limit = trim( (string) $request->get_param( 'download_limit' ) );
			$product->set_download_limit( '' === $limit ? -1 : max( -1, (int) $limit ) );
		}

		if ( $request->has_param( 'download_expiry' ) ) {
			$expiry = trim( (string) $request->get_param( 'download_expiry' ) );
			$product->set_download_expiry( '' === $expiry ? -1 : max( -1, (int) $expiry ) );
		}

		if ( $request->has_param( 'tax_status' ) ) {
			$tax_status = sanitize_key( (string) $request->get_param( 'tax_status' ) );
			if ( in_array( $tax_status, array( 'taxable', 'shipping', 'none' ), true ) ) {
				$product->set_tax_status( $tax_status );
			}
		}

		if ( $request->has_param( 'tax_class' ) ) {
			$product->set_tax_class( sanitize_title( (string) $request->get_param( 'tax_class' ) ) );
		}

		if ( $request->has_param( 'catalog_visibility' ) ) {
			$visibility = sanitize_key( (string) $request->get_param( 'catalog_visibility' ) );
			if ( in_array( $visibility, array( 'visible', 'catalog', 'search', 'hidden' ), true ) ) {
				$product->set_catalog_visibility( $visibility );
			}
		}

		if ( $request->has_param( 'menu_order' ) ) {
			$product->set_menu_order( (int) $request->get_param( 'menu_order' ) );
		}

		if ( $request->has_param( 'sold_individually' ) ) {
			$product->set_sold_individually( filter_var( $request->get_param( 'sold_individually' ), FILTER_VALIDATE_BOOLEAN ) );
		}

		if ( $request->has_param( 'reviews_allowed' ) ) {
			$product->set_reviews_allowed( filter_var( $request->get_param( 'reviews_allowed' ), FILTER_VALIDATE_BOOLEAN ) );
		}

		if ( $request->has_param( 'purchase_note' ) ) {
			$product->set_purchase_note( wp_kses_post( (string) $request->get_param( 'purchase_note' ) ) );
		}

		if ( $request->has_param( 'shipping_class_id' ) ) {
			$product->set_shipping_class_id( max( 0, (int) $request->get_param( 'shipping_class_id' ) ) );
		}

		if ( $request->has_param( 'upsell_ids' ) ) {
			$product->set_upsell_ids( array_values( array_filter( array_map( 'absint', (array) $request->get_param( 'upsell_ids' ) ) ) ) );
		}

		if ( $request->has_param( 'cross_sell_ids' ) ) {
			$product->set_cross_sell_ids( array_values( array_filter( array_map( 'absint', (array) $request->get_param( 'cross_sell_ids' ) ) ) ) );
		}

		foreach ( array( 'sale_from' => 'set_date_on_sale_from', 'sale_to' => 'set_date_on_sale_to' ) as $param => $setter ) {
			if ( $request->has_param( $param ) ) {
				$value = trim( (string) $request->get_param( $param ) );
				$product->$setter( '' === $value ? null : $value );
			}
		}

		if ( $request->has_param( 'manage_stock' ) ) {
			$manage = filter_var( $request->get_param( 'manage_stock' ), FILTER_VALIDATE_BOOLEAN );
			$product->set_manage_stock( $manage );

			if ( $manage && null !== $request->get_param( 'stock_quantity' ) ) {
				$product->set_stock_quantity( (int) $request->get_param( 'stock_quantity' ) );
			}
		} elseif ( $request->has_param( 'stock_quantity' ) && null !== $request->get_param( 'stock_quantity' ) && '' !== $request->get_param( 'stock_quantity' ) ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( (int) $request->get_param( 'stock_quantity' ) );
		}

		if ( $request->has_param( 'stock_status' ) ) {
			$stock_status = sanitize_key( (string) $request->get_param( 'stock_status' ) );
			if ( in_array( $stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
				$product->set_stock_status( $stock_status );
			}
		}

		if ( $request->has_param( 'backorders' ) ) {
			$backorders = sanitize_key( (string) $request->get_param( 'backorders' ) );
			if ( in_array( $backorders, array( 'no', 'notify', 'yes' ), true ) ) {
				$product->set_backorders( $backorders );
			}
		}

		if ( $request->has_param( 'low_stock_amount' ) ) {
			$product->set_low_stock_amount( (int) $request->get_param( 'low_stock_amount' ) );
		}

		if ( $request->has_param( 'weight' ) ) {
			$product->set_weight( wc_format_decimal( (string) $request->get_param( 'weight' ) ) );
		}

		foreach ( array( 'length', 'width', 'height' ) as $dim ) {
			if ( $request->has_param( $dim ) ) {
				$setter = 'set_' . $dim;
				$product->$setter( wc_format_decimal( (string) $request->get_param( $dim ) ) );
			}
		}

		if ( $request->has_param( 'image_id' ) ) {
			$product->set_image_id( max( 0, (int) $request->get_param( 'image_id' ) ) );
		}

		if ( $request->has_param( 'gallery_ids' ) ) {
			$raw = $request->get_param( 'gallery_ids' );
			if ( is_string( $raw ) ) {
				$raw = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
			}
			$gallery = array_values( array_filter( array_map( 'absint', (array) $raw ) ) );
			$product->set_gallery_image_ids( $gallery );
		}

		if ( $request->has_param( 'categories' ) ) {
			$raw = $request->get_param( 'categories' );
			if ( is_string( $raw ) ) {
				$raw = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
			}
			$ids = array();

			foreach ( (array) $raw as $cat ) {
				if ( is_numeric( $cat ) ) {
					$term = get_term( (int) $cat, 'product_cat' );
					if ( $term && ! is_wp_error( $term ) ) {
						$ids[] = (int) $term->term_id;
					}
				} else {
					$name = sanitize_text_field( (string) $cat );
					if ( '' === $name ) {
						continue;
					}
					$existing = term_exists( $name, 'product_cat' );
					if ( $existing ) {
						$ids[] = (int) ( is_array( $existing ) ? $existing['term_id'] : $existing );
					} else {
						$created = wp_insert_term( $name, 'product_cat' );
						if ( ! is_wp_error( $created ) ) {
							$ids[] = (int) $created['term_id'];
						}
					}
				}
			}

			$product->set_category_ids( array_values( array_unique( $ids ) ) );
		}

		if ( $request->has_param( 'tags' ) ) {
			$raw = $request->get_param( 'tags' );
			if ( is_string( $raw ) ) {
				$raw = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
			}
			$product->set_tag_ids( array() );
			$tag_ids = array();

			foreach ( (array) $raw as $tag ) {
				$name = sanitize_text_field( (string) $tag );
				if ( '' === $name ) {
					continue;
				}
				$existing = term_exists( $name, 'product_tag' );
				if ( $existing ) {
					$tag_ids[] = (int) ( is_array( $existing ) ? $existing['term_id'] : $existing );
				} else {
					$created = wp_insert_term( $name, 'product_tag' );
					if ( ! is_wp_error( $created ) ) {
						$tag_ids[] = (int) $created['term_id'];
					}
				}
			}

			$product->set_tag_ids( array_map( 'intval', $tag_ids ) );
		}

		if ( $request->has_param( 'attributes' ) ) {
			$raw        = $request->get_param( 'attributes' );
			$attributes = array();

			if ( is_array( $raw ) ) {
				$position = 0;
				foreach ( $raw as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$name = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
					if ( '' === $name ) {
						continue;
					}
					$values = $row['values'] ?? ( $row['options'] ?? array() );
					if ( is_string( $values ) ) {
						$values = array_filter( array_map( 'trim', explode( '|', $values ) ) );
					}
					$attribute = new WC_Product_Attribute();
					$attribute->set_name( $name );
					$attribute->set_options( array_values( (array) $values ) );
					$attribute->set_position( $position );
					$attribute->set_visible( ! isset( $row['visible'] ) || filter_var( $row['visible'], FILTER_VALIDATE_BOOLEAN ) );
					$attribute->set_variation( ! empty( $row['variation'] ) && filter_var( $row['variation'], FILTER_VALIDATE_BOOLEAN ) );
					$attributes[] = $attribute;
					$position++;
				}
			}

			$product->set_attributes( $attributes );
		}

		return true;
	}

	/**
	 * ویرایش کامل محصول.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function product_update( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$product = wc_get_product( (int) $request->get_param( 'id' ) );

		if ( ! $product ) {
			return SB_Auth::error( 'sb_not_found', 'محصول یافت نشد.', 404 );
		}

		if ( $product->is_type( 'variation' ) ) {
			return SB_Auth::error( 'sb_variation', 'تنوع‌ها از این مسیر قابل ویرایش نیستند.', 400 );
		}

		$result = self::apply_product_params( $product, $request );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$product->save();

		SB_Activity::log( 'product_updated', 'product', $product->get_id(), 'محصول ویرایش شد: ' . $product->get_name() );

		return rest_ensure_response( self::shape_product( wc_get_product( $product->get_id() ), true ) );
	}

	/**
	 * حذف محصول (زباله‌دان یا حذف کامل).
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function product_delete( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$product = wc_get_product( (int) $request->get_param( 'id' ) );

		if ( ! $product ) {
			return SB_Auth::error( 'sb_not_found', 'محصول یافت نشد.', 404 );
		}

		$force = filter_var( $request->get_param( 'force' ), FILTER_VALIDATE_BOOLEAN );
		$name  = $product->get_name();
		$id    = $product->get_id();

		$product->delete( $force );

		SB_Activity::log( 'product_deleted', 'product', $id, 'محصول حذف شد: ' . $name );

		return rest_ensure_response( array( 'ok' => true, 'id' => $id, 'message' => $force ? 'محصول برای همیشه حذف شد.' : 'محصول به زباله‌دان منتقل شد.' ) );
	}

	/**
	 * کپی محصول.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function product_duplicate( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$product = wc_get_product( (int) $request->get_param( 'id' ) );

		if ( ! $product || ! $product->is_type( 'simple' ) ) {
			return SB_Auth::error( 'sb_not_found', 'برای کپی، محصول ساده لازم است.', 400 );
		}

		$copy = clone $product;

		if ( method_exists( $copy, 'set_id' ) ) {
			$copy->set_id( 0 );
		}
		$copy->set_name( $product->get_name() . ' (کپی)' );
		$copy->set_status( 'draft' );
		$copy->set_sku( '' );
		$copy->set_date_created( null );
		$copy->set_total_sales( 0 );
		$copy->save();

		SB_Activity::log( 'product_duplicated', 'product', $copy->get_id(), 'محصول کپی شد از #' . $product->get_id() );

		return rest_ensure_response( self::shape_product( wc_get_product( $copy->get_id() ), true ) );
	}

	/**
	 * دسته‌ها و برچسب‌های محصول برای انتخاب.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function product_terms( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 500 ) );
		$tags = get_terms( array( 'taxonomy' => 'product_tag', 'hide_empty' => false, 'number' => 500 ) );

		$shape = static function ( $terms ) {
			$out = array();
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$out[] = array(
						'id'     => (int) $term->term_id,
						'name'   => $term->name,
						'parent' => (int) $term->parent,
						'count'  => (int) $term->count,
					);
				}
			}
			return $out;
		};

		$shipping_classes = taxonomy_exists( 'product_shipping_class' )
			? get_terms( array( 'taxonomy' => 'product_shipping_class', 'hide_empty' => false, 'number' => 200 ) )
			: array();

		return rest_ensure_response(
			array(
				'categories' => $shape( $cats ),
				'tags'       => $shape( $tags ),
				'shipping_classes' => $shape( $shipping_classes ),
				'statuses'   => array(
					array( 'slug' => 'publish', 'label' => 'منتشرشده' ),
					array( 'slug' => 'draft', 'label' => 'پیش‌نویس' ),
					array( 'slug' => 'pending', 'label' => 'در انتظار بررسی' ),
					array( 'slug' => 'private', 'label' => 'خصوصی' ),
				),
			)
		);
	}

	/**
	 * لیست کوپن‌ها.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function coupons( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$paging = SB_REST::pagination( $request, 20, 50 );
		$search = sanitize_text_field( (string) $request->get_param( 'search' ) );

		$query = new WP_Query(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => $paging['per_page'],
				'paged'          => $paging['page'],
				's'              => $search,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$items = array();

		foreach ( $query->posts as $post ) {
			$coupon = new WC_Coupon( $post->ID );
			$items[] = self::shape_coupon( $coupon );
		}

		return rest_ensure_response(
			array(
				'items'    => $items,
				'total'    => (int) $query->found_posts,
				'pages'    => (int) $query->max_num_pages,
				'page'     => $paging['page'],
				'per_page' => $paging['per_page'],
			)
		);
	}

	/**
	 * شکل کوپن.
	 *
	 * @param WC_Coupon $coupon کوپن.
	 * @return array
	 */
	private static function shape_coupon( $coupon ) {
		$expires = $coupon->get_date_expires();

		return array(
			'id'                => (int) $coupon->get_id(),
			'code'              => $coupon->get_code(),
			'description'       => $coupon->get_description(),
			'discount_type'     => $coupon->get_discount_type(),
			'amount'            => $coupon->get_amount(),
			'free_shipping'     => (bool) $coupon->get_free_shipping(),
			'date_expires'      => $expires ? $expires->date( 'Y-m-d' ) : '',
			'usage_limit'       => $coupon->get_usage_limit(),
			'usage_limit_per_user' => $coupon->get_usage_limit_per_user(),
			'used_by_count'     => is_array( $coupon->get_used_by() ) ? count( $coupon->get_used_by() ) : 0,
			'individual_use'    => (bool) $coupon->get_individual_use(),
			'minimum_amount'    => $coupon->get_minimum_amount(),
			'maximum_amount'    => $coupon->get_maximum_amount(),
			'product_ids'       => array_map( 'intval', (array) $coupon->get_product_ids() ),
			'excluded_product_ids' => array_map( 'intval', (array) $coupon->get_excluded_product_ids() ),
			'email_restrictions' => array_values( (array) $coupon->get_email_restrictions() ),
		);
	}

	/**
	 * یک کوپن.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function coupon( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$coupon = new WC_Coupon( (int) $request->get_param( 'id' ) );

		if ( ! $coupon->get_id() ) {
			return SB_Auth::error( 'sb_not_found', 'کوپن یافت نشد.', 404 );
		}

		return rest_ensure_response( self::shape_coupon( $coupon ) );
	}

	/**
	 * ذخیره کوپن (ساخت یا ویرایش).
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function coupon_save( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$id     = (int) $request->get_param( 'id' );
		$coupon = $id ? new WC_Coupon( $id ) : new WC_Coupon();

		if ( $id && ! $coupon->get_id() ) {
			return SB_Auth::error( 'sb_not_found', 'کوپن یافت نشد.', 404 );
		}

		$code = sanitize_text_field( (string) $request->get_param( 'code' ) );
		if ( '' !== $code ) {
			$coupon->set_code( $code );
		} elseif ( ! $id ) {
			return SB_Auth::error( 'sb_missing', 'کد کوپن لازم است.', 400 );
		}

		$types = array( 'fixed_cart', 'percent', 'fixed_product' );
		if ( $request->has_param( 'discount_type' ) ) {
			$type = sanitize_key( (string) $request->get_param( 'discount_type' ) );
			if ( in_array( $type, $types, true ) ) {
				$coupon->set_discount_type( $type );
			}
		}

		if ( $request->has_param( 'amount' ) ) {
			$coupon->set_amount( (float) $request->get_param( 'amount' ) );
		}

		if ( $request->has_param( 'description' ) ) {
			$coupon->set_description( sanitize_text_field( (string) $request->get_param( 'description' ) ) );
		}

		if ( $request->has_param( 'free_shipping' ) ) {
			$coupon->set_free_shipping( filter_var( $request->get_param( 'free_shipping' ), FILTER_VALIDATE_BOOLEAN ) );
		}

		if ( $request->has_param( 'individual_use' ) ) {
			$coupon->set_individual_use( filter_var( $request->get_param( 'individual_use' ), FILTER_VALIDATE_BOOLEAN ) );
		}

		if ( $request->has_param( 'date_expires' ) ) {
			$date = sanitize_text_field( (string) $request->get_param( 'date_expires' ) );
			$coupon->set_date_expires( '' === $date ? null : strtotime( $date . ' 23:59:59' ) );
		}

		if ( $request->has_param( 'usage_limit' ) ) {
			$coupon->set_usage_limit( max( 0, (int) $request->get_param( 'usage_limit' ) ) );
		}

		if ( $request->has_param( 'usage_limit_per_user' ) ) {
			$coupon->set_usage_limit_per_user( max( 0, (int) $request->get_param( 'usage_limit_per_user' ) ) );
		}

		if ( $request->has_param( 'minimum_amount' ) ) {
			$val = (string) $request->get_param( 'minimum_amount' );
			$coupon->set_minimum_amount( '' === $val ? '' : wc_format_decimal( $val ) );
		}

		if ( $request->has_param( 'maximum_amount' ) ) {
			$val = (string) $request->get_param( 'maximum_amount' );
			$coupon->set_maximum_amount( '' === $val ? '' : wc_format_decimal( $val ) );
		}

		if ( $request->has_param( 'product_ids' ) ) {
			$coupon->set_product_ids( array_values( array_filter( array_map( 'absint', (array) $request->get_param( 'product_ids' ) ) ) ) );
		}

		if ( $request->has_param( 'excluded_product_ids' ) ) {
			$coupon->set_excluded_product_ids( array_values( array_filter( array_map( 'absint', (array) $request->get_param( 'excluded_product_ids' ) ) ) ) );
		}

		if ( $request->has_param( 'email_restrictions' ) ) {
			$raw   = $request->get_param( 'email_restrictions' );
			$emails = is_string( $raw ) ? explode( ',', $raw ) : (array) $raw;
			$coupon->set_email_restrictions( array_values( array_filter( array_map( 'sanitize_email', array_map( 'trim', $emails ) ) ) ) );
		}

		$saved_id = $coupon->save();

		if ( ! $saved_id ) {
			return SB_Auth::error( 'sb_save_failed', 'ذخیره کوپن انجام نشد.', 500 );
		}

		SB_Activity::log( 'coupon_saved', 'coupon', (int) $saved_id, ( $id ? 'کوپن ویرایش شد: ' : 'کوپن ساخته شد: ' ) . $coupon->get_code() );

		return rest_ensure_response( self::shape_coupon( new WC_Coupon( $saved_id ) ) );
	}

	/**
	 * حذف کوپن.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function coupon_delete( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$coupon = new WC_Coupon( (int) $request->get_param( 'id' ) );

		if ( ! $coupon->get_id() ) {
			return SB_Auth::error( 'sb_not_found', 'کوپن یافت نشد.', 404 );
		}

		$code = $coupon->get_code();
		$coupon->delete( true );

		SB_Activity::log( 'coupon_deleted', 'coupon', 0, 'کوپن حذف شد: ' . $code );

		return rest_ensure_response( array( 'ok' => true, 'message' => 'کوپن حذف شد.' ) );
	}

	/**
	 * لیست مشتریان فروشگاه.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function customers( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$paging = SB_REST::pagination( $request, 20, 50 );
		$search = sanitize_text_field( (string) $request->get_param( 'search' ) );

		$args = array(
			'limit'   => $paging['per_page'],
			'page'    => $paging['page'],
			'paginate'=> true,
			'orderby' => 'registered',
			'order'   => 'DESC',
			'return'  => 'objects',
		);

		if ( '' !== $search ) {
			$args['search'] = '*' . $search . '*';
			$args['search_fields'] = array( 'username', 'email', 'first_name', 'last_name' );
		}

		$role = sanitize_key( (string) $request->get_param( 'role' ) );
		if ( in_array( $role, array( 'all', 'customer', 'subscriber' ), true ) ) {
			if ( 'all' !== $role ) {
				$args['role'] = $role;
			}
		} else {
			$args['role'] = 'customer';
		}

		$result = wc_get_customers( $args );
		$items  = array();

		foreach ( $result->customers as $customer ) {
			$items[] = array(
				'id'         => (int) $customer->get_id(),
				'name'       => trim( $customer->get_first_name() . ' ' . $customer->get_last_name() ) ?: $customer->get_username(),
				'username'   => $customer->get_username(),
				'email'      => $customer->get_email(),
				'orders'     => (int) $customer->get_order_count(),
				'spent'      => (float) $customer->get_total_spent(),
				'registered' => $customer->get_date_created() ? $customer->get_date_created()->format( 'c' ) : '',
				'city'       => $customer->get_billing_city(),
				'phone'      => $customer->get_billing_phone(),
			);
		}

		return rest_ensure_response(
			array(
				'items'    => $items,
				'total'    => (int) $result->total,
				'pages'    => (int) $result->max_num_pages,
				'page'     => $paging['page'],
				'per_page' => $paging['per_page'],
			)
		);
	}

	/**
	 * یک مشتری با سفارش‌هایش.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function customer( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$user = get_user_by( 'id', (int) $request->get_param( 'id' ) );

		if ( ! $user ) {
			return SB_Auth::error( 'sb_not_found', 'مشتری یافت نشد.', 404 );
		}

		$customer = new WC_Customer( $user->ID );
		$orders   = wc_get_orders(
			array(
				'customer' => $user->ID,
				'limit'    => 10,
				'orderby'  => 'date',
				'order'    => 'DESC',
				'return'   => 'objects',
			)
		);
		$rows = array();
		foreach ( $orders as $order ) {
			$rows[] = self::shape_order( $order );
		}

		return rest_ensure_response(
			array(
				'id'         => (int) $user->ID,
				'name'       => $customer->get_first_name() ? trim( $customer->get_first_name() . ' ' . $customer->get_last_name() ) : $user->display_name,
				'username'   => $user->user_login,
				'email'      => $customer->get_email(),
				'orders'     => (int) $customer->get_order_count(),
				'spent'      => (float) $customer->get_total_spent(),
				'registered' => $customer->get_date_created() ? $customer->get_date_created()->format( 'c' ) : '',
				'address'    => trim( implode( '، ', array_filter( array( $customer->get_billing_state(), $customer->get_billing_city(), $customer->get_billing_address_1() ) ) ) ),
				'phone'      => $customer->get_billing_phone(),
				'recent'     => $rows,
			)
		);
	}

	/**
	 * لیست دیدگاه‌های محصول.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function reviews( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$paging = SB_REST::pagination( $request, 20, 50 );
		$status = (string) $request->get_param( 'status' );

		$args = array(
			'post_type'      => 'product',
			'comment_type'   => 'review',
			'status'         => 'all' === $status || '' === $status ? 'all' : ( 'approve' === $status ? 'approve' : ( 'hold' === $status ? 'hold' : ( 'spam' === $status ? 'spam' : 'all' ) ) ),
			'number'         => $paging['per_page'],
			'offset'         => ( $paging['page'] - 1 ) * $paging['per_page'],
			'orderby'        => 'comment_date_gmt',
			'order'          => 'DESC',
		);

		$search = sanitize_text_field( (string) $request->get_param( 'search' ) );
		if ( '' !== $search ) {
			$args['search'] = $search;
		}

		$comments = get_comments( $args );
		$total    = (int) get_comments( array_merge( $args, array( 'count' => true, 'number' => 0, 'offset' => 0 ) ) );
		$items    = array();

		foreach ( $comments as $comment ) {
			$items[] = array(
				'id'      => (int) $comment->comment_ID,
				'author'  => $comment->comment_author,
				'email'   => $comment->comment_author_email,
				'content' => wp_strip_all_tags( $comment->comment_content ),
				'rating'  => (int) get_comment_meta( $comment->comment_ID, 'rating', true ),
				'status'  => (int) $comment->comment_approved === 1 ? 'approved' : ( 'spam' === $comment->comment_approved ? 'spam' : 'hold' ),
				'date'    => $comment->comment_date,
				'product' => array(
					'id'   => (int) $comment->comment_post_ID,
					'name' => get_the_title( $comment->comment_post_ID ),
				),
			);
		}

		return rest_ensure_response(
			array(
				'items'    => $items,
				'total'    => $total,
				'pages'    => (int) ceil( $total / $paging['per_page'] ),
				'page'     => $paging['page'],
				'per_page' => $paging['per_page'],
			)
		);
	}

	/**
	 * تغییر وضعیت دیدگاه محصول.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function review_status( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$id   = (int) $request->get_param( 'id' );
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		$map  = array(
			'approve' => 1,
			'hold'    => 0,
			'spam'    => 'spam',
			'trash'   => 'trash',
		);

		if ( ! isset( $map[ $status ] ) ) {
			return SB_Auth::error( 'sb_bad_status', 'وضعیت نامعتبر است.', 400 );
		}

		$comment = get_comment( $id );

		if ( ! $comment ) {
			return SB_Auth::error( 'sb_not_found', 'دیدگاه یافت نشد.', 404 );
		}

		wp_set_comment_status( $id, $map[ $status ] );

		SB_Activity::log( 'review_status', 'review', $id, 'وضعیت دیدگاه محصول تغییر کرد: ' . $status );

		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * پاسخ به دیدگاه محصول.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function review_reply( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$id      = (int) $request->get_param( 'id' );
		$content = sanitize_textarea_field( (string) $request->get_param( 'content' ) );
		$comment = get_comment( $id );

		if ( ! $comment ) {
			return SB_Auth::error( 'sb_not_found', 'دیدگاه یافت نشد.', 404 );
		}

		if ( '' === $content ) {
			return SB_Auth::error( 'sb_missing', 'متن پاسخ را بنویسید.', 400 );
		}

		$reply_id = wp_insert_comment(
			array(
				'comment_post_ID'      => (int) $comment->comment_post_ID,
				'comment_parent'       => $id,
				'comment_content'      => $content,
				'comment_author'       => wp_get_current_user()->display_name,
				'comment_author_email' => wp_get_current_user()->user_email,
				'comment_approved'     => 1,
				'comment_type'         => 'review',
			)
		);

		if ( ! $reply_id ) {
			return SB_Auth::error( 'sb_save_failed', 'پاسخ ثبت نشد.', 500 );
		}

		return rest_ensure_response( array( 'ok' => true, 'id' => (int) $reply_id ) );
	}

	/**
	 * حذف دیدگاه محصول.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function review_delete( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$id = (int) $request->get_param( 'id' );

		if ( ! get_comment( $id ) ) {
			return SB_Auth::error( 'sb_not_found', 'دیدگاه یافت نشد.', 404 );
		}

		wp_delete_comment( $id, true );

		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * گزارش‌های فروشگاه.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function reports( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$days = max( 1, min( 365, (int) $request->get_param( 'days' ) ?: 30 ) );
		$tz   = wp_timezone();
		$end  = new DateTimeImmutable( 'now', $tz );
		$from = $end->modify( '-' . ( $days - 1 ) . ' days' )->setTime( 0, 0, 0 );

		$orders = wc_get_orders(
			array(
				'limit'        => 1000,
				'status'       => array( 'processing', 'completed', 'on-hold' ),
				'date_created' => $from->getTimestamp() . '...' . $end->modify( '+1 day' )->getTimestamp(),
				'return'       => 'objects',
			)
		);

		$total      = 0.0;
		$count      = 0;
		$items_sold = 0;
		$by_status  = array();
		$by_payment = array();
		$daily      = array();
		$products   = array();

		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$day = $end->modify( "-{$i} days" )->format( 'Y-m-d' );
			$daily[ $day ] = array( 'date' => $day, 'total' => 0.0, 'orders' => 0 );
		}

		foreach ( $orders as $order ) {
			$status = $order->get_status();
			$amount = (float) $order->get_total();
			$day    = $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d' ) : '';
			$pay    = $order->get_payment_method_title();
			$pay    = '' !== $pay ? $pay : 'سایر';

			if ( in_array( $status, array( 'processing', 'completed' ), true ) ) {
				$total += $amount;
				$count++;
				if ( isset( $daily[ $day ] ) ) {
					$daily[ $day ]['total'] += $amount;
					$daily[ $day ]['orders']++;
				}
			}

			if ( ! isset( $by_status[ $status ] ) ) {
				$by_status[ $status ] = array( 'status' => $status, 'label' => wc_get_order_status_name( $status ), 'count' => 0, 'total' => 0.0 );
			}
			$by_status[ $status ]['count']++;
			$by_status[ $status ]['total'] += $amount;

			if ( ! isset( $by_payment[ $pay ] ) ) {
				$by_payment[ $pay ] = array( 'label' => $pay, 'count' => 0, 'total' => 0.0 );
			}
			$by_payment[ $pay ]['count']++;
			$by_payment[ $pay ]['total'] += $amount;

			foreach ( $order->get_items() as $item ) {
				$items_sold += (int) $item->get_quantity();
				$pid = (int) $item->get_product_id();
				if ( ! isset( $products[ $pid ] ) ) {
					$products[ $pid ] = array(
						'id'    => $pid,
						'name'  => $item->get_name(),
						'qty'   => 0,
						'total' => 0.0,
					);
				}
				$products[ $pid ]['qty']   += (int) $item->get_quantity();
				$products[ $pid ]['total'] += (float) $item->get_total();
			}
		}

		$products = array_values( $products );
		usort( $products, static function ( $a, $b ) { return $b['total'] <=> $a['total']; } );

		$status_list = array_values( $by_status );
		usort( $status_list, static function ( $a, $b ) { return $b['count'] <=> $a['count']; } );

		$payments = array_values( $by_payment );
		usort( $payments, static function ( $a, $b ) { return $b['total'] <=> $a['total']; } );

		return rest_ensure_response(
			array(
				'currency' => get_woocommerce_currency(),
				'symbol'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'days'     => $days,
				'total'    => round( $total, 2 ),
				'orders'   => $count,
				'items'    => $items_sold,
				'average'  => $count > 0 ? round( $total / $count, 2 ) : 0,
				'truncated'=> count( $orders ) >= 1000,
				'daily'    => array_values( $daily ),
				'products' => array_slice( $products, 0, 12 ),
				'statuses' => $status_list,
				'payments' => array_slice( $payments, 0, 10 ),
			)
		);
	}

	/**
	 * تنظیمات فروشگاه.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function settings( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		return rest_ensure_response( self::settings_data() );
	}

	/**
	 * داده تنظیمات فروشگاه.
	 *
	 * @return array
	 */
	private static function settings_data() {
		$currencies = get_woocommerce_currencies();

		return array(
			'currency'      => get_woocommerce_currency(),
			'currency_symbol' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'currencies'    => array_map(
				static function ( $code, $name ) {
					return array( 'code' => $code, 'label' => $name . ' (' . $code . ')' );
				},
				array_keys( $currencies ),
				array_values( $currencies )
			),
			'store_name'    => get_option( 'woocommerce_store_name', get_option( 'blogname' ) ),
			'store_address' => get_option( 'woocommerce_store_address', '' ),
			'store_address_2' => get_option( 'woocommerce_store_address_2', '' ),
			'store_city'    => get_option( 'woocommerce_store_city', '' ),
			'store_postcode'=> get_option( 'woocommerce_store_postcode', '' ),
			'store_country' => get_option( 'woocommerce_default_country', '' ),
			'weight_unit'   => get_option( 'woocommerce_weight_unit', 'kg' ),
			'dimension_unit'=> get_option( 'woocommerce_dimension_unit', 'cm' ),
			'calc_taxes'    => 'yes' === get_option( 'woocommerce_calc_taxes', 'no' ),
			'enable_coupons'=> 'yes' === get_option( 'woocommerce_enable_coupons', 'yes' ),
			'price_decimals'=> (int) get_option( 'woocommerce_price_num_decimals', 0 ),
			'price_thousand_sep' => get_option( 'woocommerce_price_thousand_sep', ',' ),
			'price_decimal_sep'  => get_option( 'woocommerce_price_decimal_sep', '.' ),
			'currency_pos'  => get_option( 'woocommerce_currency_pos', 'left' ),
			'price_positions' => array(
				array( 'slug' => 'left', 'label' => 'چپ' ),
				array( 'slug' => 'right', 'label' => 'راست' ),
				array( 'slug' => 'left_space', 'label' => 'چپ با فاصله' ),
				array( 'slug' => 'right_space', 'label' => 'راست با فاصله' ),
			),
			'ship_to_countries' => get_option( 'woocommerce_ship_to_countries', '' ),
			'enable_guest_checkout' => 'yes' === get_option( 'woocommerce_enable_guest_checkout', 'yes' ),
			'enable_reviews' => 'yes' === get_option( 'woocommerce_enable_reviews', 'yes' ),
		);
	}

	/**
	 * ذخیره تنظیمات فروشگاه.
	 *
	 * @param WP_REST_Request $request درخواست.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function settings_save( $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return SB_Auth::error( 'sb_no_woo', 'ووکامرس نصب نیست.', 400 );
		}

		$map = array(
			'store_name'    => array( 'woocommerce_store_name', 'text' ),
			'store_address' => array( 'woocommerce_store_address', 'text' ),
			'store_address_2' => array( 'woocommerce_store_address_2', 'text' ),
			'store_city'    => array( 'woocommerce_store_city', 'text' ),
			'store_postcode'=> array( 'woocommerce_store_postcode', 'text' ),
			'store_country' => array( 'woocommerce_default_country', 'text' ),
			'weight_unit'   => array( 'woocommerce_weight_unit', 'text' ),
			'dimension_unit'=> array( 'woocommerce_dimension_unit', 'text' ),
		);

		foreach ( $map as $param => $config ) {
			if ( $request->has_param( $param ) ) {
				update_option( $config[0], sanitize_text_field( (string) $request->get_param( $param ) ) );
			}
		}

		$bool_map = array(
			'calc_taxes'            => 'woocommerce_calc_taxes',
			'enable_coupons'        => 'woocommerce_enable_coupons',
			'enable_guest_checkout' => 'woocommerce_enable_guest_checkout',
			'enable_reviews'        => 'woocommerce_enable_reviews',
		);

		foreach ( $bool_map as $param => $option ) {
			if ( $request->has_param( $param ) ) {
				update_option( $option, filter_var( $request->get_param( $param ), FILTER_VALIDATE_BOOLEAN ) ? 'yes' : 'no' );
			}
		}

		if ( $request->has_param( 'currency' ) ) {
			$currency  = strtoupper( sanitize_text_field( (string) $request->get_param( 'currency' ) ) );
			$supported = get_woocommerce_currencies();
			if ( isset( $supported[ $currency ] ) ) {
				update_option( 'woocommerce_currency', $currency );
			}
		}

		if ( $request->has_param( 'currency_pos' ) ) {
			$pos = sanitize_key( (string) $request->get_param( 'currency_pos' ) );
			if ( in_array( $pos, array( 'left', 'right', 'left_space', 'right_space' ), true ) ) {
				update_option( 'woocommerce_currency_pos', $pos );
			}
		}

		if ( $request->has_param( 'price_decimals' ) ) {
			update_option( 'woocommerce_price_num_decimals', max( 0, min( 6, (int) $request->get_param( 'price_decimals' ) ) ) );
		}

		if ( $request->has_param( 'price_thousand_sep' ) ) {
			update_option( 'woocommerce_price_thousand_sep', sanitize_text_field( (string) $request->get_param( 'price_thousand_sep' ) ) );
		}

		if ( $request->has_param( 'price_decimal_sep' ) ) {
			update_option( 'woocommerce_price_decimal_sep', sanitize_text_field( (string) $request->get_param( 'price_decimal_sep' ) ) );
		}

		SB_Activity::log( 'woo_settings', 'woo', 0, 'تنظیمات فروشگاه ذخیره شد' );

		return rest_ensure_response( self::settings_data() );
	}
}
