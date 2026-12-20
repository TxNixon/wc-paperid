<?php
/**
 * Paper.id Helper Class
 *
 * Utility functions for Paper.id WooCommerce integration.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Paper_ID_Helper {

    /**
     * Format phone number to standard Indonesian phone format if needed.
     *
     * @param string $phone Customer phone number.
     * @return string Formatted phone number.
     */
    public static function format_phone( $phone ) {
        $phone = preg_replace( '/[^0-9]/', '', $phone );
        if ( substr( $phone, 0, 1 ) === '0' ) {
            $phone = '62' . substr( $phone, 1 );
        }
        return $phone;
    }

    /**
     * Map Paper.id transaction status to WooCommerce status.
     *
     * @param string $paper_status Status received from Paper.id callback/API.
     * @return string WooCommerce order status slug.
     */
    public static function map_status( $paper_status ) {
        $status_upper = strtoupper( trim( $paper_status ) );

        switch ( $status_upper ) {
            case 'PAID':
            case 'SETTLED':
            case 'SUCCESS':
            case 'COMPLETED':
                return 'processing';

            case 'PENDING':
            case 'UNPAID':
                return 'pending';

            case 'EXPIRED':
                return 'cancelled';

            case 'FAILED':
            case 'DENIED':
                return 'failed';

            default:
                return 'on-hold';
        }
    }

    /**
     * Get clean items payload for Paper.id API from WooCommerce Order.
     *
     * @param WC_Order $order WooCommerce Order object.
     * @return array List of items formatted for API payload.
     */
    public static function get_order_items_payload( $order ) {
        $items = array();

        foreach ( $order->get_items() as $item_id => $item ) {
            $product = $item->get_product();
            $items[] = array(
                'name'     => mb_substr( $item->get_name(), 0, 100 ),
                'quantity' => (int) $item->get_quantity(),
                'price'    => (float) $order->get_item_total( $item, false, true ),
                'sku'      => $product ? $product->get_sku() : '',
            );
        }

        // Add shipping if any
        if ( (float) $order->get_shipping_total() > 0 ) {
            $items[] = array(
                'name'     => __( 'Shipping Fee', 'paper-id-woocommerce' ),
                'quantity' => 1,
                'price'    => (float) $order->get_shipping_total(),
                'sku'      => 'SHIPPING',
            );
        }

        // Add fee/taxes adjustment if total discrepancy exists
        return $items;
    }

    /**
     * Readable label for the channel a buyer paid with, from a callback's payment_info.method
     * and payment_info.channel (e.g. qris/qris, bank_transfer/bni, credit_card/VISA).
     *
     * @param string $method  Raw payment_info.method.
     * @param string $channel Raw payment_info.channel.
     * @return string Label such as "QRIS", "VA BNI", "Kartu Kredit (VISA)", or '' when both are empty.
     */
    public static function payment_channel_label( $method, $channel ) {
        $method  = strtolower( trim( (string) $method ) );
        $channel = trim( (string) $channel );
        $name    = self::channel_name( $channel );

        switch ( $method ) {
            case 'qris':
                return 'QRIS';
            case 'bank_transfer':
            case 'virtual_account':
            case 'va':
                return trim( 'VA ' . $name );
            case 'credit_card':
            case 'card':
                return $name ? 'Kartu Kredit (' . $name . ')' : 'Kartu Kredit';
            case 'ewallet':
            case 'e_wallet':
            case 'e-wallet':
                return $name ? $name : 'E-Wallet';
            case 'mitra_pembayaran_digital':
                return $name ? 'Mitra Pembayaran Digital (' . $name . ')' : 'Mitra Pembayaran Digital';
        }

        $method_name = ucwords( str_replace( array( '_', '-' ), ' ', $method ) );
        if ( '' === $method_name ) {
            return $name;
        }
        return $name && strtolower( $name ) !== strtolower( $method_name ) ? $method_name . ' (' . $name . ')' : $method_name;
    }

    /**
     * Readable name of a Paper.id channel code (bank, card network, e-wallet, partner).
     *
     * @param string $channel Raw channel code.
     * @return string
     */
    private static function channel_name( $channel ) {
        $known = array(
            'bri_papercard' => 'BRI Papercard',
            'mastercard'    => 'Mastercard',
            'shopeepay'     => 'ShopeePay',
            'linkaja'       => 'LinkAja',
            'gopay'         => 'GoPay',
            'tokopedia'     => 'Tokopedia',
            'blibli'        => 'Blibli',
            'akulaku'       => 'Akulaku',
            'kredivo'       => 'Kredivo',
            'indodana'      => 'Indodana',
            'jenius'        => 'Jenius',
        );
        $key = strtolower( $channel );
        if ( isset( $known[ $key ] ) ) {
            return $known[ $key ];
        }
        // Short codes are bank / network / wallet acronyms: BCA, BNI, BRI, BSI, VISA, JCB, OVO, DANA.
        if ( strlen( $channel ) <= 4 ) {
            return strtoupper( $channel );
        }
        return ucwords( str_replace( array( '_', '-' ), ' ', $key ) );
    }

    /**
     * Logger utility wrapper for WooCommerce.
     *
     * @param string $message Message to log.
     * @param string $level Log level (info, debug, warning, error).
     */
    public static function log( $message, $level = 'info' ) {
        if ( class_exists( 'WC_Logger' ) ) {
            $logger = wc_get_logger();
            $context = array( 'source' => 'paper-id-woocommerce' );
            $logger->log( $level, $message, $context );
        }
    }
}
