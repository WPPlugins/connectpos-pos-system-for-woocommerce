<?php
/**
 * Plugin Name: ConnectPOS Point of Sale | WooCommerce POS Plugin
 * Description: Integrate WooCommerce with ConnectPOS.
 * Author: ConnectPOS
 * Author URI: https://github.com/nssoldier
 * version: 22.01.19
 * Text Domain: https://connectpos.com
 *
 * @package POSRPGC
 */

namespace ConnectPOS;

use Exception;
use WC_API_Exception;
use WC_Customer;
use WC_Points_Rewards_Manager;
use WC_REST_Authentication;
use WP_Error;
use WP_REST_Server;

defined('ABSPATH') || exit;

/**
 * Class WooCommerceByConnectPOS
 * @package ConnectPOS
 */
class WooCommerceByConnectPOS
{
	public $locale = '';

	/**
	 * WooCommerceByConnectPOS constructor.
	 */
	public function __construct()
	{
		global $wpdb;

		if (class_exists('WC_Points_Rewards_Manager')) {
			$query = "SELECT * FROM {$wpdb->usermeta} WHERE meta_key = %s";
			$rp_metas = $wpdb->get_results($wpdb->prepare($query, 'wc_rp'));

			if (count($rp_metas) === 0) {
				$query = "SELECT * FROM {$wpdb->users}";
				$users = $wpdb->get_results($wpdb->prepare($query));
				if (count($users) > 0) {
					for ($i = 0; $i < count($users); $i++) {
						$_data = array(
							'user_id'        => $users[$i]->ID,
							'meta_key'         => 'wc_rp',
							'meta_value' => WC_Points_Rewards_Manager::get_users_points($users[$i]->ID)
						);
						$format = array(
							'%d',
							'%s',
							'%d'
						);
						$wpdb->insert(
							$wpdb->usermeta,
							$_data,
							$format
						);
					}
				}
			}
		}

		add_action('rest_api_init', function () {
			if (class_exists('Polylang_Woocommerce')) {
				register_rest_field(
					'product',
					'meta_data',
					array(
						'get_callback'    => array($this, 'wcbcp_prepare_locale_for_product'),
						'update_callback'    => array($this, 'update_locale_for_product'),
						'schema'          => array(
							'type' => 'array'
						)
					)
				);
			}
		});

		add_action('rest_api_init', function () {
			register_rest_route('wc/v3', 'gift-card', array(
				'methods' => WP_REST_SERVER::READABLE, // array( 'GET', 'POST', 'PUT', )
				'callback' => array($this, 'wcbcp_get_gift_card')
			));
			new WC_REST_Authentication();
		});

		add_action('rest_api_init', function () {
			register_rest_route('wc/v3', 'reward-points-options', array(
				'methods' => 'GET', // array( 'GET', 'POST', 'PUT', )
				'callback' => array($this, 'wcbcp_get_reward_points_options')
			));
			new WC_REST_Authentication();
		});

		add_action('rest_api_init', function () {
			register_rest_route('wc/v3', 'order-refunds', array(
				'methods' => 'GET', // array( 'GET', 'POST', 'PUT', )
				'callback' => array($this, 'wcbcp_get_refund_orders')
			));
			new WC_REST_Authentication();
		});

		add_action('rest_api_init', function () {
			register_rest_route('wc/v3', 'timezone', array(
				'methods' => 'GET', // array( 'GET', 'POST', 'PUT', )
				'callback' => array($this, 'wcbcp_get_current_timezone')
			));
			new WC_REST_Authentication();
		});

		add_action('user_register', array($this, 'wcbcp_change_wc_rp'), 10, 1);

		add_action('wc_points_rewards_after_set_points_balance', array($this, 'wcbcp_change_wc_rp'), 10, 1);

		add_action('wc_points_rewards_after_increase_points', array($this, 'wcbcp_change_wc_rp'), 10, 1);

		add_action('wc_points_rewards_after_reduce_points', array($this, 'wcbcp_change_wc_rp'), 10, 1);

		add_action('woocommerce_order_status_changed', array($this, 'wcbcp_calculate_order_total'), 10, 1);

		add_action('woocommerce_new_order', array($this, 'wcbcp_email_setup_locale'), 10, 1);

		add_action('woocommerce_update_order', array($this, 'wcbcp_update_metadata_after_create_order'), 10, 1);

		add_action('woocommerce_order_after_calculate_totals', array($this, 'wcbcp_handle_conflict_refund'), 9, 0);

		add_filter('woocommerce_adjust_non_base_location_prices', '__return_false');

		add_filter('woocommerce_order_hide_zero_taxes', '__return_false');

		add_filter('woocommerce_rest_product_object_query', array($this, 'wcbcp_handle_filter_products_by_gmt'), 10, 2);

		add_filter('woocommerce_rest_prepare_product_object', array($this, 'wpbcp_add_variants_to_product_response'), 20, 3);

		add_filter('woocommerce_rest_prepare_product_variation_object', array($this, 'wpbcp_add_variants_to_product_response'), 20, 3);

		add_filter('woocommerce_rest_prepare_shop_order_object', array($this, 'wpbcp_add_variants_to_order_response'), 20, 3);

		add_filter('woocommerce_rest_prepare_shop_order_refund_object', array($this, 'wpbcp_add_variants_to_order_response'), 20, 3);
	}

	/**
	 * @return mixed
	 */
	function wpbcp_add_variants_to_product_response($response, $object, $request) {
		$variations = $response->data['variations'];
		$variations_res = array();
		$variations_array = array();
		if (!empty($variations) && is_array($variations)) {
			foreach ($variations as $variation) {
				$variation_id = $variation;
				$variation = new \WC_Product_Variation($variation_id);
				$variations_res['id'] = $variation_id;
				$variations_res['on_sale'] = $variation->is_on_sale();
				$variations_res['regular_price'] = (float)$variation->get_regular_price();
				$variations_res['sale_price'] = (float)$variation->get_sale_price();
				$variations_res['sku'] = $variation->get_sku();
				$variations_res['quantity'] = $variation->get_stock_quantity();
				$variations_res['manage_stock'] = $variation->get_manage_stock();
				$variations_res['backorders'] = $variation->get_backorders();
				if ($variations_res['quantity'] == null) {
					$variations_res['quantity'] = '';
				}
				$variations_res['stock'] = $variation->get_stock_quantity();

				$attributes = array();
				// variation attributes
				foreach ( $variation->get_variation_attributes() as $attribute_name => $attribute ) {
					// taxonomy-based attributes are prefixed with `pa_`, otherwise simply `attribute_`
					$attributes[] = array(
						'name'   => wc_attribute_label( str_replace( 'attribute_', '', $attribute_name ), $variation ),
						'slug'   => str_replace( 'attribute_', '', wc_attribute_taxonomy_slug( $attribute_name ) ),
						'option' => $attribute,
					);
				}

				$variations_res['attributes'] = $attributes;
				$variations_array[] = $variations_res;
			}
		}
		$response->data['product_variations'] = $variations_array;

		return $response;
	}

	/**
	 * @return mixed
	 */
	function wpbcp_add_variants_to_order_response($response, $object, $request) {
		if ($response->data != null) {
			if (!empty($response->data['date_modified_gmt'])) {
				$response->data['date_modified'] = $response->data['date_modified_gmt'];
			}

			if (!empty($response->data['date_created_gmt'])) {
				$response->data['date_created'] = $response->data['date_created_gmt'];
			}

			if (!empty($response->data['date_completed_gmt'])) {
				$response->data['date_completed'] = $response->data['date_completed_gmt'];
			}

			if (!empty($response->data['date_paid_gmt'])) {
				$response->data['date_paid'] = $response->data['date_paid_gmt'];
			}
		}

		return $response;
	}

	/**
	 * @return void
	 */
	public function wcbcp_handle_conflict_refund()
	{
		if (class_exists('\ADP\BaseVersion\Includes\Context') && class_exists('\ADP\BaseVersion\Includes\External\WcCartStatsCollector')) {
			remove_all_actions('woocommerce_order_after_calculate_totals', 10);
		}
	}

	/**
	 * @param $user_id
	 *
	 * @return void
	 * @throws Exception
	 */
	public function wcbcp_change_wc_rp($user_id)
	{
		if (class_exists('WC_Customer') && class_exists('WC_Points_Rewards_Manager')) {
			$customer = new WC_Customer($user_id);
			global $wpdb;
			$point = WC_Points_Rewards_Manager::get_users_points($user_id);
			$query = "SELECT * FROM {$wpdb->usermeta} WHERE meta_key = %s AND user_id=%d";
			$wc_rp = $wpdb->get_results($wpdb->prepare($query, 'wc_rp', $user_id));
			if (count($wc_rp) > 0) {
				$wpdb->update(
					$wpdb->usermeta,
					array(
						'meta_value' => $point
					),
					array(
						'user_id' => $user_id,
						'meta_key' => 'wc_rp'
					),
					array('%d'),
					array('%d', '%s')
				);
			} else {
				$wpdb->insert(
					$wpdb->usermeta,
					array(
						'meta_value' => $point,
						'user_id' => $user_id,
						'meta_key' => 'wc_rp'
					)
				);
			}
			do_action('woocommerce_update_customer', $customer->get_id(), $customer);
		}
	}

	/**
	 * @param $order_id
	 *
	 * @return void
	 * @throws Exception
	 */
	public function wcbcp_update_metadata_after_create_order($order_id)
	{
		if (class_exists('WC_Customer')) {
			global $wpdb;

			remove_action('woocommerce_update_order', array($this, 'wcbcp_update_metadata_after_create_order'), 10);
			$query = "SELECT * FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id=%d";
			$_wc_gc_code = $wpdb->get_results($wpdb->prepare($query, '_wc_gc_code', $order_id));
			$query = "SELECT * FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id=%d";
			$_wc_gc_redeemed = $wpdb->get_results($wpdb->prepare($query, '_wc_gc_redeemed', $order_id));
			$query = "SELECT * FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id=%d";
			$_old_gc_code = $wpdb->get_results($wpdb->prepare($query, '_old_gc_code', $order_id));
			if ($_wc_gc_code[0]->meta_value != "" && $_wc_gc_redeemed[0]->meta_value != "") {
				$query = "SELECT * FROM {$wpdb->prefix}woocommerce_gc_cards WHERE code=%s";
				$code_detail = $wpdb->get_results($wpdb->prepare($query, $_wc_gc_code[0]->meta_value));
				$order = wc_get_order($order_id);
				$customer = array('email' => "", 'id' => 0);
				if ($order->customer_id > 0) {
					$customer = new WC_Customer($order->customer_id);
				}

				if (count($_old_gc_code) == 0 || ($_old_gc_code[0]->meta_value != $_wc_gc_code[0]->meta_value)) {
					$wpdb->insert(
						'wp_woocommerce_gc_activity',
						array(
							'user_id' => $customer->get_id(),
							'user_email' => $customer->email,
							'type'   => 'used',
							'object_id'   => $order_id,
							'gc_id' => floatval($code_detail[0]->id),
							'gc_code' => $_wc_gc_code[0]->meta_value,
							'amount' => floatval($_wc_gc_redeemed[0]->meta_value),
							'date' => time(),
							'note' => ''
						)
					);
					$wpdb->insert(
						$wpdb->postmeta,
						array(
							'post_id' => $order_id,
							'meta_key' => '_old_gc_code',
							'meta_value' => $_wc_gc_code[0]->meta_value
						)
					);
					$wpdb->update(
						$wpdb->prefix . 'woocommerce_gc_cards',
						array(
							'remaining' => floatval($code_detail[0]->remaining) - floatval($_wc_gc_redeemed[0]->meta_value)
						),
						array(
							'code' => $_wc_gc_code[0]->meta_value
						),
						array('%f'),
						array('%s')
					);
				}
			}
		}
	}

	/**
	 * @return string
	 */
	public function wcbcp_plugin_locale()
	{
		return $this->locale;
	}

	/**
	 * @param $order_id
	 */
	public function wcbcp_email_setup_locale($order_id)
	{
		if (class_exists('Polylang_Woocommerce')) {
			global $wpdb;
			$query = "SELECT * FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id=%d";
			$locale = $wpdb->get_results($wpdb->prepare($query, 'locale', $order_id));
			if ($locale && count($locale) > 0) {
				$locale_value = $locale[0]->meta_value;
				$query = "SELECT * FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s AND description LIKE CONCAT('%',%s,'%',%s,'%')";
				$language_term = $wpdb->get_results($wpdb->prepare($query, 'language', 'locale', $locale_value));
				if ($language_term && count($language_term) > 0) {
					$language_term_id = $language_term[0]->term_taxonomy_id;
					$query = "SELECT * FROM {$wpdb->term_relationships} WHERE object_id = %d AND term_taxonomy_id = %d";
					$term_relationship = $wpdb->get_results($wpdb->prepare($query, $order_id, $language_term_id));
					if (count($term_relationship) == 0) {
						add_filter('woocommerce_email_setup_locale', '__return_true', 100);
						$list_locale = pll_languages_list(array(
							'fields' => 'locale'
						));
						for ($i = 0; $i < count($list_locale); $i++) {
							$elem = $list_locale[$i];
							$locale_lang = explode("_", $elem)[0];
							if ($locale_lang == $locale_value) {
								$this->locale = $elem;
								add_filter('plugin_locale', array($this, 'wcbcp_plugin_locale'), 100);
								add_filter('locale', array($this, 'wcbcp_plugin_locale'), 100);
							}
						}

						$wpdb->insert(
							'wp_term_relationships',
							array(
								'object_id' => $order_id,
								'term_taxonomy_id' => $language_term_id,
								'term_order'   => 0
							)
						);
					}
				}
			}
		}
	}

	/**
	 * @param $order_id
	 */
	public function wcbcp_calculate_order_total($order_id)
	{
		if (class_exists('WC_Customer') && class_exists('WC_Points_Rewards_Manager')) {
			global $wpdb;
			$query = "SELECT * FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id=%d";
			$wc_points_redeemed = $wpdb->get_results($wpdb->prepare($query, '_wc_points_redeemed', $order_id));
			$query = "SELECT * FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id=%d";
			$_wc_points_earned = $wpdb->get_results($wpdb->prepare($query, '_wc_points_earned', $order_id));
			$query = "SELECT * FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id=%d";
			$order_total = $wpdb->get_results($wpdb->prepare($query, '_order_total', $order_id));
			$query = "SELECT * FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id=%d";
			$_cart_discount = $wpdb->get_results($wpdb->prepare($query, '_cart_discount', $order_id));
			$order = wc_get_order($order_id);
			if (!empty($wc_points_redeemed) && $wc_points_redeemed->meta_value !== '0') {
				$point = floatval(WC_Points_Rewards_Manager::calculate_points_value(floatval($wc_points_redeemed[0]->meta_value)));
				$point_earned_reduce = floatval(WC_Points_Rewards_Manager::calculate_points_value($point));
				$point_earned = floatval($_wc_points_earned[0]->meta_value) - floatval($point_earned_reduce);
				if (floatval($_wc_points_earned[0]->meta_value) < 0) {
					$point_earned = 0;
				}

				$wpdb->update(
					$wpdb->postmeta,
					array(
						'meta_value' => strval($point + floatval($_cart_discount->meta_value))
					),
					array(
						'post_id' => $order_id,
						'meta_key' => '_cart_discount'
					),
					array('%s'),
					array('%d', '%s')
				);
				$wpdb->update(
					$wpdb->postmeta,
					array(
						'meta_value' => $point_earned
					),
					array(
						'post_id' => $order_id,
						'meta_key' => '_wc_points_earned'
					),
					array('%s'),
					array('%d', '%s')
				);
				$rp_point = WC_Points_Rewards_Manager::get_users_points($order->customer_id);
				$wpdb->update(
					$wpdb->usermeta,
					array(
						'meta_value' => floatval($rp_point) - floatval($wc_points_redeemed[0]->meta_value),
					),
					array(
						'user_id' => $order->customer_id,
						'meta_key' => 'wc_rp'
					),
					array('%d'),
					array('%d', '%s')
				);
				$wpdb->insert(
					$wpdb->prefix . 'wc_points_rewards_user_points_log',
					array(
						'user_id' => $order->customer_id,
						'points'   => floatval($wc_points_redeemed[0]->meta_value),
						'type'   => 'order-redeem',
						'order_id'   => $order_id
					)
				);
				$wpdb->update(
					$wpdb->prefix . 'wc_points_rewards_user_points_log',
					array(
						'points'   => $point_earned
					),
					array(
						'type'   => 'order-placed',
						'order_id'   => $order_id
					),
					array('%d'),
					array('%s', '%d')
				);
				$wpdb->insert(
					$wpdb->prefix . 'wc_points_rewards_user_points',
					array(
						'user_id' => $order->customer_id,
						'points'   => $point_earned,
						'points_balance' => -floatval($wc_points_redeemed[0]->meta_value),
						'order_id'   => $order_id
					)
				);
				if (count($order_total)) {
					$wpdb->update(
						$wpdb->postmeta,
						array(
							'meta_value' => floatval($order_total[0]->meta_value) - floatval($point)
						),
						array(
							'post_id' => $order_id,
							'meta_key' => '_order_total'
						),
						array('%s'),
						array('%d', '%s')
					);
				}
			}
		}
	}

	/**
	 * @param $order_id
	 * @param $id
	 * @param null $fields
	 * @param array $filter
	 *
	 * @return array
	 */
	public function wcbcp_get_order_refund($order_id, $id, $fields = null, $filter = array())
	{
		if (class_exists('Exception') && class_exists('WP_Error')) {
			global $wpdb;
			try {
				// Validate order ID
				if (is_wp_error($order_id)) {
					return $order_id;
				}

				$id = absint($id);

				if (empty($id)) {
					throw new Exception('woocommerce_api_invalid_order_refund_id', __('Invalid order refund ID.', 'woocommerce'), 400);
				}

				$order  = wc_get_order($order_id);
				$refund = wc_get_order($id);

				if (!$refund) {
					throw new Exception('woocommerce_api_invalid_order_refund_id', __('An order refund with the provided ID could not be found.', 'woocommerce'), 404);
				}

				$line_items = array();

				// Add line items
				foreach ($refund->get_items() as $item_id => $item) {
					$product    = $item->get_product();
					$hideprefix = (isset($filter['all_item_meta']) && 'true' === $filter['all_item_meta']) ? null : '_';
					$item_meta  = $item->get_formatted_meta_data($hideprefix);

					foreach ($item_meta as $key => $values) {
						$item_meta[$key]->label = $values->display_key;
						unset($item_meta[$key]->display_key);
						unset($item_meta[$key]->display_value);
					}

					$query = "SELECT * FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_key = %s AND order_item_id=%d";
					$_refunded_item_id = $wpdb->get_results($wpdb->prepare($query, '_refunded_item_id', $item_id));

					$meta = array(
						'id' => intval($_refunded_item_id[0]->meta_id),
						'key' => $_refunded_item_id[0]->meta_key,
						'value' => $_refunded_item_id[0]->meta_value,
						'display_key' => $_refunded_item_id[0]->meta_key,
						'display_value' => $_refunded_item_id[0]->meta_value
					);

					$line_items[] = array(
						'id'               => $item_id,
						'subtotal'         => wc_format_decimal($order->get_line_subtotal($item), 2),
						'subtotal_tax'     => wc_format_decimal($item->get_subtotal_tax(), 2),
						'total'            => wc_format_decimal($order->get_line_total($item), 2),
						'total_tax'        => wc_format_decimal($order->get_line_tax($item), 2),
						'price'            => wc_format_decimal($order->get_item_total($item), 2),
						'quantity'         => $item->get_quantity(),
						'tax_class'        => $item->get_tax_class(),
						'name'             => $item->get_name(),
						'product_id'       => $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id(),
						'sku'              => is_object($product) ? $product->get_sku() : null,
						'meta_data'             => array($meta),
						'refunded_item_id' => (int) $item->get_meta('refunded_item_id')
					);
				}

				$order_refund = array(
					'id'         => $refund->get_id(),
					'created_at' => $refund->get_date_created() ? $refund->get_date_created() . '' : 0,
					'amount'     => wc_format_decimal($refund->get_amount(), 2),
					'reason'     => $refund->get_reason(),
					'line_items' => $line_items
				);

				return $order_refund;
			} catch (Exception $e) {
				return array();
			}
		}
	}

	/**
	 * @param $data
	 *
	 * @return mixed
	 */
	public function wcbcp_get_refund_orders($data)
	{
		if ($data->get_param('order_ids') === null  || trim($data->get_param('order_ids')) === '') {
			return json_decode("{}");
		}
		$order_ids = explode(',', $data->get_param('order_ids'));
		for ($i = 0; $i < count($order_ids); $i++) {
			$order_id = $order_ids[$i];
			$order = wc_get_order($order_id);

			$refund_items = wc_get_orders(array(
				'type'   => 'shop_order_refund',
				'parent' => $order_id,
				'limit'  => -1,
				'return' => 'ids'
			));
			$order_refunds = array();

			foreach ($refund_items as $refund_id) {
				$order_refunds[] = $this->wcbcp_get_order_refund($order_id, $refund_id);
			}

			$orders["$order_id"] = $order_refunds;
		}
		return $orders;
	}

	/**
	 * @return array
	 */
	public function wcbcp_get_current_timezone()
	{
		return array(
			'timezone' => wp_timezone_string()
		);
	}

	/**
	 * @return array|object|null
	 */
	public function wcbcp_get_reward_points_options()
	{
		global $wpdb;

		$query = "SELECT * FROM {$wpdb->options} WHERE option_name LIKE '%s'";
		$reward_points_options = $wpdb->get_results($wpdb->prepare($query, 'wc_points_rewards%'));

		return $reward_points_options;
	}

	/**
	 * @param $data
	 *
	 * @return array|mixed
	 */
	public function wcbcp_get_gift_card($data)
	{
		global $wpdb;
		$query = "SELECT * FROM {$wpdb->prefix}woocommerce_gc_cards WHERE code = %s";
		$code_detail = $wpdb->get_results($wpdb->prepare($query, $data->get_param('code')));
		$order = wc_get_order($code_detail[0]->order_id);
		$code_detail[0]->customer_id = strval($order->customer_id);

		if (count($code_detail) === 0) {
			return array();
		}

		return $code_detail[0];
	}

	/**
	 * @param $object
	 *
	 * @return mixed
	 */
	function wcbcp_prepare_locale_for_product($object)
	{
		$url_permalink = parse_url($object['permalink']);
		$url_path = $url_permalink['path'];
		$url_path_arr = explode("/", trim($url_path));
		$locale = pll_default_language();
		$url_path_arr_length = count($url_path_arr);
		for ($i = 0; $i < $url_path_arr_length; $i++) {
			$elem = $url_path_arr[$i];
			$previous_elem = $url_path_arr[$i - 1];
			$previous_elem_length = strlen($previous_elem);
			if ($elem == 'product' && $previous_elem_length == 2) {
				$locale = $previous_elem;
			}
		}

		$meta = $object['meta_data'];
		$meta[count($meta)] = array(
			'key' => 'locale',
			'value' => $locale
		);

		return $meta;
	}

	function wcbcp_handle_filter_products_by_gmt(array $args, \WP_REST_Request $request) {
		$modified_after = $request->get_param('modified_after_gmt');
		$modified_before = $request->get_param('modified_before_gmt');

		if ($modified_after) {
			$args['date_query'][0]['column'] = 'post_modified_gmt';
			$args['date_query'][0]['after'] = $modified_after;
		}

		if ($modified_before) {
			$args['date_query'][0]['column'] = 'post_modified_gmt';
			$args['date_query'][0]['before'] = $modified_before;
		}

		return $args;
	}
}

$GLOBALS['woocommerce_by_connectpos'] = new WooCommerceByConnectPOS();
