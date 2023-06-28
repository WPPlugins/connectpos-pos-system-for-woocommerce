<?php
/**
 * Description: ConnectPOS Integration with WooCommerce Customer.
 * Author: ConnectPOS
 *
 * @package ConnectPOS\Integration
 */

namespace ConnectPOS\Integration;

use WC_REST_Authentication;
use WP_REST_Request;
use WP_REST_SERVER;

/**
 * Class Cpos_Customer
 * @package ConnectPOS\Integration
 */
class Cpos_Customer {

    /**
     * CposOrder constructor.
     *
     * @return void
     */
    public function __construct() {
        add_action( 'user_register', array( $this, 'cpc_init_session' ), 10);
        add_action( 'woocommerce_new_customer', array( $this, 'cpc_close_session' ), 10);
        add_action('rest_api_init', function () {
            register_rest_route('wc/v3', 'roles', [
                'methods'             => WP_REST_SERVER::READABLE,
                'callback'            => array($this, 'cpc_get_editable_roles'),
                'permission_callback' => '__return_true',
            ]);
            new WC_REST_Authentication();
        });
    }

    /**
     * @param int $customer_id
     *
     * @return void
     */
    public function cpc_init_session(int $customer_id) {
        WC()->initialize_session();
    }

    /**
     * @param int $customer_id
     *
     * @return void
     */
    public function cpc_close_session(int $customer_id) {
        if ( is_null(WC()->session) ) {
            return;
        }
        WC()->session = null;
    }

    /**
     * @param WP_REST_Request $data
     *
     * @return void
     */
    public function cpc_get_editable_roles(WP_REST_Request $data) {
        $roles = [];
        foreach (wp_roles()->roles as $key => $value) {
            $roles[count($roles)] = [
                'code' => $key,
                'name' => $value['name'],
            ];
        }
        return $roles;
    }
}