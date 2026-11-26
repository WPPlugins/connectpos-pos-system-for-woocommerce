<?php

namespace ConnectPOS\Integration;

class Cpos_Order_CustomAttribute {
    const SETTING_GROUP = 'order_custom_attributes';

    public function __construct() {
        if ( ! is_plugin_active( 'advanced-custom-fields/acf.php' )
            && ! is_plugin_active( 'advanced-custom-fields-pro/acf.php' ) ) {
            return;
        }

        add_filter( 'woocommerce_settings_groups', array( $this, 'cpca_register_setting_group' ) );
        add_filter( 'woocommerce_settings-' . self::SETTING_GROUP, array( $this, 'cpca_get_setting_attributes' ) );
        add_action( 'rest_api_init', array( $this, 'cpca_register_field_key' ) );
    }

    /**
     * WooCommerce strips unknown keys from a setting response, so the ACF field
     * key is added back as a registered REST field.
     */
    public function cpca_register_field_key() {
        register_rest_field(
            'setting',
            'field_key',
            array(
                'get_callback' => array( $this, 'cpca_get_field_key' ),
                'schema'       => array(
                    'description' => 'ACF field key of the order custom attribute.',
                    'type'        => 'string',
                    'context'     => array( 'view', 'edit' ),
                    'readonly'    => true,
                ),
            )
        );
    }

    /**
     * @param $setting
     * @return string
     */
    public function cpca_get_field_key( $setting ) {
        $fields = $this->cpca_get_order_choice_fields();
        $name   = isset( $setting['id'] ) ? $setting['id'] : '';

        return isset( $fields[ $name ]['key'] ) ? $fields[ $name ]['key'] : '';
    }

    /**
     * @param $groups
     * @return mixed
     */
    public function cpca_register_setting_group( $groups ) {
        $groups[] = array(
            'id'          => self::SETTING_GROUP,
            'label'       => 'Order Custom Attributes',
            'description' => 'Order fields the cashier fills in on the POS checkout screen.',
        );

        return $groups;
    }

    /**
     * @param $settings
     * @return mixed
     */
    public function cpca_get_setting_attributes( $settings ) {
        foreach ( $this->cpca_get_order_choice_fields() as $name => $field ) {
            $settings[] = array(
                'id'         => $name,
                'option_key' => $name,
                'label'      => empty( $field['label'] ) ? $name : $field['label'],
                'type'       => 'select',
                'default'    => '',
                'options'    => $this->cpca_prepare_options( $field['choices'] ),
            );
        }

        return $settings;
    }

    /**
     * @return array
     */
    protected function cpca_get_order_choice_fields() {
        if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) ) {
            return array();
        }

        $groups = array_merge(
            acf_get_field_groups( array( 'post_type' => 'shop_order' ) ),
            acf_get_field_groups( array( 'woocommerce_order' => 'shop_order' ) )
        );

        $fields = array();

        foreach ( $groups as $group ) {
            foreach ( (array) acf_get_fields( $group ) as $field ) {
                if ( empty( $field['name'] ) || empty( $field['choices'] ) || isset( $fields[ $field['name'] ] ) ) {
                    continue;
                }

                $fields[ $field['name'] ] = $field;
            }
        }

        return $fields;
    }

    /**
     * @param $choices
     * @return array
     */
    protected function cpca_prepare_options( $choices ) {
        $options = array();

        foreach ( (array) $choices as $value => $label ) {
            $options[ (string) $value ] = ( '' === $label || null === $label ) ? (string) $value : $label;
        }

        return $options;
    }
}
