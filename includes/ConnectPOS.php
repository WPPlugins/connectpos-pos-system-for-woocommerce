<?php
/**
 * Description: ConnectPOS Class
 * Author: ConnectPOS
 *
 * @package ConnectPOS
 */

namespace ConnectPOS;

use ConnectPOS\Integration\Cpos_Integrate;

/**
 * Class ConnectPOS
 * @package ConnectPOS
 */
class ConnectPOS {
    const PLUGIN_CODE = 'connectpos';

    /**
     * WooCommerceByConnectPOS constructor.
     *
     * @param Cpos_Integrate $integration
     */
    public function __construct( Cpos_Integrate $integration ) {
        $integration->cpi_init();

        add_filter( 'woocommerce_adjust_non_base_location_prices', array( $this, 'cp_pos_rest_only' ) );
        add_filter( 'woocommerce_order_hide_zero_taxes', array( $this, 'cp_pos_rest_only' ) );
    }

    /**
     * Limit ConnectPOS's tax overrides to WooCommerce REST API traffic.
     *
     * @param bool $value Value passed by WooCommerce or an earlier filter.
     *
     * @return bool
     */
    public function cp_pos_rest_only( $value ) {
        if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
            return $value;
        }

        $route = isset( $GLOBALS['wp']->query_vars['rest_route'] )
            ? (string) $GLOBALS['wp']->query_vars['rest_route']
            : '';

        return preg_match( '#^/wc/v[123](/|$)#', $route ) ? false : $value;
    }
}