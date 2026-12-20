<?php
/**
 * Paper.id WooCommerce Payment Gateway Class
 *
 * Extends WC_Payment_Gateway to provide Paper.id payment integration.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WC_Gateway_Paper_ID extends WC_Payment_Gateway {

    /**
     * Custom Header that Paper.id must send with every callback (set under Callback > Custom Headers).
     */
    const CALLBACK_TOKEN_HEADER = 'X-Paperid-Token';

    /**
     * Environment mode.
     * @var string
     */
    public $environment;

    /**
     * Paper.id Client ID.
     * @var string
     */
    public $client_id;

    /**
     * Paper.id Client Secret.
     * @var string
     */
    public $client_secret;

    /**
     * Logging setting.
     * @var bool
     */
    public $logging;

    /**
     * Constructor.
     */
    public function __construct() {
        $this->id                 = 'paper_id';
        $this->icon               = apply_filters( 'woocommerce_paper_id_icon', PAPER_ID_WC_URL . 'assets/images/paper-logo.svg' );
        $this->has_fields         = false;
        $this->method_title       = __( 'Paper.id Payment Gateway', 'paper-id-woocommerce' );
        $this->method_description = __( 'Terima pembayaran Kartu Kredit, QRIS, Virtual Account, dan E-Wallet secara otomatis melalui Paper.id.', 'paper-id-woocommerce' );

        // Load the settings.
        $this->init_form_fields();
        $this->init_settings();

        // Define user set variables.
        $this->title         = $this->get_option( 'title' );
        $this->description   = $this->get_option( 'description' );
        $this->environment   = $this->get_option( 'environment', 'sandbox' );
        $this->client_id     = $this->get_option( 'client_id' );
        $this->client_secret = $this->get_option( 'client_secret' );
        $this->logging       = 'yes' === $this->get_option( 'logging', 'no' );

        // Save admin options
        add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );

        // Webhook / Callback Handler
        add_action( 'woocommerce_api_wc_gateway_paper_id', array( $this, 'handle_webhook' ) );
    }

    /**
     * Checkout logo: the official Paper.id logo (from paper.id) at a fixed height, so the theme
     * cannot stretch it.
     *
     * @return string
     */
    public function get_icon() {
        if ( ! $this->icon ) {
            return parent::get_icon();
        }
        $icon = sprintf(
            '<img src="%s" alt="Paper.id" width="106" height="36" style="height:36px;width:auto;max-width:100%%;" />',
            // ?ver= so browsers drop a cached old logo: the server caches images for years.
            esc_url( add_query_arg( 'ver', PAPER_ID_WC_VERSION, WC_HTTPS::force_https_url( $this->icon ) ) )
        );
        return apply_filters( 'woocommerce_gateway_icon', $icon, $this->id );
    }

    /**
     * Initialize Gateway Settings Form Fields.
     */
    public function init_form_fields() {
        $callback_url = add_query_arg( 'wc-api', 'wc_gateway_paper_id', home_url( '/' ) );

        $this->form_fields = array(
            'enabled' => array(
                'title'   => __( 'Aktifkan/Nonaktifkan', 'paper-id-woocommerce' ),
                'type'    => 'checkbox',
                'label'   => __( 'Aktifkan Pembayaran Paper.id', 'paper-id-woocommerce' ),
                'default' => 'no',
            ),
            'title' => array(
                'title'       => __( 'Judul Pembayaran', 'paper-id-woocommerce' ),
                'type'        => 'text',
                'description' => __( 'Judul yang dilihat pelanggan saat checkout.', 'paper-id-woocommerce' ),
                'default'     => __( 'Kartu Kredit / QRIS / Transfer via Paper.id', 'paper-id-woocommerce' ),
                'desc_tip'    => true,
            ),
            'description' => array(
                'title'       => __( 'Deskripsi Pembayaran', 'paper-id-woocommerce' ),
                'type'        => 'textarea',
                'description' => __( 'Deskripsi yang dilihat pelanggan saat memilih metode ini.', 'paper-id-woocommerce' ),
                'default'     => __( 'Bayar dengan aman menggunakan Kartu Kredit (Visa/Mastercard), QRIS, Virtual Account, atau E-Wallet via Paper.id.', 'paper-id-woocommerce' ),
                'desc_tip'    => true,
            ),
            'environment' => array(
                'title'       => __( 'Mode Environment', 'paper-id-woocommerce' ),
                'type'        => 'select',
                'description' => __( 'Pilih Sandbox untuk pengujian atau Production untuk transaksi live.', 'paper-id-woocommerce' ),
                'default'     => 'sandbox',
                'desc_tip'    => true,
                'options'     => array(
                    'sandbox'    => __( 'Sandbox (Pengujian)', 'paper-id-woocommerce' ),
                    'production' => __( 'Production (Live / Nyata)', 'paper-id-woocommerce' ),
                ),
            ),
            'client_id' => array(
                'title'       => __( 'Client ID', 'paper-id-woocommerce' ),
                'type'        => 'text',
                'description' => __( 'Client ID dari Settings > API Dashboard di akun Paper.id Anda.', 'paper-id-woocommerce' ),
                'default'     => '',
            ),
            'client_secret' => array(
                'title'       => __( 'Client Secret', 'paper-id-woocommerce' ),
                'type'        => 'password',
                'description' => __( 'Client Secret dari Settings > API Dashboard di akun Paper.id Anda.', 'paper-id-woocommerce' ),
                'default'     => '',
            ),
            'custom_payment_url' => array(
                'title'       => __( 'PaperPay In / Payment Link (Opsional)', 'paper-id-woocommerce' ),
                'type'        => 'text',
                'placeholder' => 'https://paper.id/pay-in/toko-anda',
                'description' => __( 'Masukkan Tautan Pembayaran / PaperPay In resmi dari Paper.id Anda jika ingin mengarahkan pelanggan langsung ke link pembayaran toko Anda.', 'paper-id-woocommerce' ),
                'default'     => '',
            ),
            'notification_section' => array(
                'title'       => __( 'Pengaturan Notifikasi Otomatis Paper.id', 'paper-id-woocommerce' ),
                'type'        => 'title',
                'description' => __( 'Atur pengiriman notifikasi invoice & link pembayaran resmi Paper.id ke pelanggan saat pesanan dibuat.', 'paper-id-woocommerce' ),
            ),
            'send_whatsapp' => array(
                'title'       => __( 'Notifikasi WhatsApp', 'paper-id-woocommerce' ),
                'type'        => 'checkbox',
                'label'       => __( 'Kirim notifikasi invoice & tagihan via WhatsApp resmi Paper.id ke nomor HP pelanggan', 'paper-id-woocommerce' ),
                'default'     => 'yes',
                'description' => __( 'Notifikasi WhatsApp hanya akan dikirim jika opsi ini diaktifkan dan nomor HP diisi saat checkout.', 'paper-id-woocommerce' ),
            ),
            'send_email' => array(
                'title'       => __( 'Notifikasi Email', 'paper-id-woocommerce' ),
                'type'        => 'checkbox',
                'label'       => __( 'Kirim notifikasi invoice & tagihan via Email resmi Paper.id ke alamat email pelanggan', 'paper-id-woocommerce' ),
                'default'     => 'yes',
                'description' => __( 'Notifikasi Email hanya akan dikirim jika opsi ini diaktifkan dan alamat email diisi saat checkout.', 'paper-id-woocommerce' ),
            ),
            'callback_url' => array(
                'title'       => __( 'Callback / Webhook URL', 'paper-id-woocommerce' ),
                'type'        => 'title',
                'description' => sprintf(
                    __( 'Salin URL ini dan daftarkan pada menu <strong>Settings &gt; API Dashboard &gt; Callback URL</strong> di Paper.id:<br><code style="background:#fff;padding:6px 10px;display:inline-block;margin-top:5px;border:1px solid #ccc;font-weight:bold;">%s</code>', 'paper-id-woocommerce' ),
                    esc_url( $callback_url )
                ),
            ),
            'callback_token' => array(
                'title'       => __( 'Callback Token', 'paper-id-woocommerce' ),
                'type'        => 'text',
                'description' => sprintf(
                    __( 'Wajib. Di Paper.id buka <strong>Callback &gt; Payment In &gt; Custom Headers</strong>, tambahkan header bernama <code>%s</code> dengan nilai token ini. Callback tanpa token yang cocok ditolak. Dibuat otomatis saat disimpan jika kosong.', 'paper-id-woocommerce' ),
                    self::CALLBACK_TOKEN_HEADER
                ),
                'default'     => '',
            ),
            'github_section' => array(
                'title'       => __( 'GitHub Auto-Update Settings', 'paper-id-woocommerce' ),
                'type'        => 'title',
                'description' => __( 'Pengaturan agar plugin ini dapat diperbarui secara otomatis dari GitHub saat ada versi baru.', 'paper-id-woocommerce' ),
            ),
            'github_repo' => array(
                'title'       => __( 'GitHub Repository', 'paper-id-woocommerce' ),
                'type'        => 'text',
                'placeholder' => 'TxNixon/wc-paperid',
                'description' => __( 'Format: <code>username/repository-name</code> (contoh: <code>TxNixon/wc-paperid</code>).', 'paper-id-woocommerce' ),
                'default'     => 'TxNixon/wc-paperid',
            ),
            'github_token' => array(
                'title'       => __( 'GitHub Personal Token (Opsional)', 'paper-id-woocommerce' ),
                'type'        => 'password',
                'description' => __( 'Hanya diisi jika repository GitHub Anda bersifat Private (Bukan Public).', 'paper-id-woocommerce' ),
                'default'     => '',
            ),
            'logging' => array(
                'title'       => __( 'Log Debugging', 'paper-id-woocommerce' ),
                'type'        => 'checkbox',
                'label'       => __( 'Aktifkan log transaksi untuk troubleshooting', 'paper-id-woocommerce' ),
                'default'     => 'no',
                'description' => sprintf( __( 'Log disimpan di WooCommerce status log (%s)', 'paper-id-woocommerce' ), '<code>WooCommerce > Status > Logs</code>' ),
            ),
        );
    }

    /**
     * Process admin options and sanitize github_repo URL automatically.
     */
    public function process_admin_options() {
        if ( isset( $_POST['woocommerce_paper_id_github_repo'] ) ) {
            $raw_repo = sanitize_text_field( wp_unslash( $_POST['woocommerce_paper_id_github_repo'] ) );
            $clean    = trim( preg_replace( '#^https?://github\.com/#i', '', $raw_repo ), '/' );
            $_POST['woocommerce_paper_id_github_repo'] = ! empty( $clean ) ? $clean : 'TxNixon/wc-paperid';
        }
        $token_key = 'woocommerce_paper_id_callback_token';
        $token     = isset( $_POST[ $token_key ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $token_key ] ) ) ) : '';
        $_POST[ $token_key ] = '' !== $token ? $token : wp_generate_password( 40, false, false );
        return parent::process_admin_options();
    }

    /**
     * Admin options page layout.
     */
    public function admin_options() {
        ?>
        <h2><?php esc_html_e( 'Paper.id Payment Gateway', 'paper-id-woocommerce' ); ?></h2>
        <div class="notice notice-info inline" style="padding:12px; margin-bottom:15px;">
            <p>
                <strong><?php esc_html_e( 'Informasi Integrasi Paper.id:', 'paper-id-woocommerce' ); ?></strong><br>
                <?php esc_html_e( 'Pastikan Anda telah mendaftar akun Paper.id dan mengaktifkan fitur Open API melalui tim Paper.id untuk mendapatkan Client ID & Client Secret.', 'paper-id-woocommerce' ); ?>
            </p>
        </div>
        <table class="form-table">
            <?php $this->generate_settings_html(); ?>
        </table>
        <?php
    }

    /**
     * Process payment and redirect to Paper.id.
     *
     * @param int $order_id WooCommerce Order ID.
     * @return array Result status and redirect URL.
     */
    public function process_payment( $order_id ) {
        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            wc_add_notice( __( 'Order tidak ditemukan.', 'paper-id-woocommerce' ), 'error' );
            return array( 'result' => 'fail' );
        }

        if ( empty( $this->client_id ) || empty( $this->client_secret ) ) {
            wc_add_notice( __( 'Konfigurasi Paper.id belum lengkap. Silakan masukkan Client ID & Client Secret di Pengaturan Admin.', 'paper-id-woocommerce' ), 'error' );
            return array( 'result' => 'fail' );
        }

        $callback_url = add_query_arg( 'wc-api', 'wc_gateway_paper_id', home_url( '/' ) );

        $api = new Paper_ID_API( $this->client_id, $this->client_secret, $this->environment, $this->logging );
        $result = $api->create_payment_request( $order, $callback_url );

        if ( is_wp_error( $result ) ) {
            wc_add_notice( $result->get_error_message(), 'error' );
            return array( 'result' => 'fail' );
        }

        if ( ! empty( $result['payment_url'] ) ) {
            // Save payment link metadata to order
            $order->update_meta_data( '_paper_id_payment_url', $result['payment_url'] );
            if ( isset( $result['raw']['data']['invoice_id'] ) ) {
                $order->update_meta_data( '_paper_id_invoice_id', $result['raw']['data']['invoice_id'] );
            }
            $order->save();

            $order->add_order_note( sprintf( __( 'Tautan pembayaran Paper.id berhasil dibuat: %s', 'paper-id-woocommerce' ), $result['payment_url'] ) );

            return array(
                'result'   => 'success',
                'redirect' => $result['payment_url'],
            );
        }

        wc_add_notice( __( 'Gagal mendapatkan URL pembayaran dari Paper.id.', 'paper-id-woocommerce' ), 'error' );
        return array( 'result' => 'fail' );
    }

    /**
     * Webhook / Callback Handler for Paper.id payment notifications.
     */
    public function handle_webhook() {
        $raw_input = file_get_contents( 'php://input' );

        // Always log incoming callback payload for troubleshooting
        Paper_ID_Helper::log( 'Incoming Callback Payload: ' . ( ! empty( $raw_input ) ? $raw_input : wp_json_encode( $_POST ) ), 'info' );

        // Only Paper.id knows the callback token (sent as a Custom Header). Reject everything else,
        // otherwise anyone who knows this URL could mark orders as paid.
        $expected_token = (string) $this->get_option( 'callback_token', '' );
        $sent_token     = isset( $_SERVER['HTTP_X_PAPERID_TOKEN'] ) ? trim( wp_unslash( $_SERVER['HTTP_X_PAPERID_TOKEN'] ) ) : '';

        if ( '' === $expected_token ) {
            Paper_ID_Helper::log( 'Callback Rejected: Callback Token belum diatur di pengaturan plugin.', 'error' );
            wp_send_json( array( 'status' => 'error', 'message' => 'Callback token not configured' ), 403 );
        }
        if ( '' === $sent_token || ! hash_equals( $expected_token, $sent_token ) ) {
            Paper_ID_Helper::log( 'Callback Rejected: header ' . self::CALLBACK_TOKEN_HEADER . ( '' === $sent_token ? ' tidak dikirim.' : ' dikirim tetapi nilainya tidak cocok.' ), 'error' );
            wp_send_json( array( 'status' => 'error', 'message' => 'Invalid callback token' ), 401 );
        }

        $data = json_decode( $raw_input, true );

        if ( empty( $data ) && ! empty( $_POST ) ) {
            $data = $_POST;
        }

        if ( empty( $data ) ) {
            Paper_ID_Helper::log( 'Callback Error: Data payload kosong.', 'warning' );
            wp_send_json( array( 'status' => 'error', 'message' => 'Empty payload' ), 400 );
        }

        // Handle Paper.id "Save and Test" or ping event
        $event = isset( $data['event'] ) ? strtolower( trim( $data['event'] ) ) : '';
        $is_test = ! empty( $data['is_test'] ) && 'false' !== $data['is_test'];
        if ( $is_test || 'test' === $event || isset( $data['ping'] ) || ( isset( $data['action'] ) && 'test' === $data['action'] ) ) {
            Paper_ID_Helper::log( 'Callback Notice: Received Paper.id Test Ping successfully.', 'info' );
            wp_send_json( array( 'status' => 'success', 'message' => 'Test ping acknowledged' ), 200 );
        }

        // Extract nested data container if present
        $payload_data = isset( $data['data'] ) && is_array( $data['data'] ) ? $data['data'] : $data;
        // "Invoice Paid" callbacks put number, status and amount inside an "invoice" object.
        $invoice_data = isset( $payload_data['invoice'] ) && is_array( $payload_data['invoice'] ) ? $payload_data['invoice'] : array();
        // "Payment In" callbacks put status and amount in "payment_info" and the invoice numbers in "additional_info.invoices".
        $payment_info = isset( $payload_data['payment_info'] ) && is_array( $payload_data['payment_info'] ) ? $payload_data['payment_info'] : array();

        // Extract order identifier
        $order_id = 0;
        if ( ! empty( $data['order_id'] ) ) {
            $order_id = (int) $data['order_id'];
        } elseif ( ! empty( $payload_data['order_id'] ) ) {
            $order_id = (int) $payload_data['order_id'];
        }

        // Check external_id (e.g. WC-15095-...)
        if ( ! $order_id ) {
            $external_id = ! empty( $data['external_id'] ) ? $data['external_id'] : ( ! empty( $payload_data['external_id'] ) ? $payload_data['external_id'] : '' );
            if ( ! empty( $external_id ) && preg_match( '/WC-(\d+)/i', $external_id, $matches ) ) {
                $order_id = (int) $matches[1];
            }
        }

        // Check invoice number or document number (e.g. INV/WC/15095-1792287138)
        if ( ! $order_id ) {
            $number_candidates = array(
                isset( $data['number'] ) ? $data['number'] : '',
                isset( $data['invoice_number'] ) ? $data['invoice_number'] : '',
                isset( $data['document_number'] ) ? $data['document_number'] : '',
                isset( $payload_data['number'] ) ? $payload_data['number'] : '',
                isset( $payload_data['invoice_number'] ) ? $payload_data['invoice_number'] : '',
                isset( $payload_data['document_number'] ) ? $payload_data['document_number'] : '',
                isset( $invoice_data['number'] ) ? $invoice_data['number'] : '',
                isset( $payload_data['ref_id'] ) ? $payload_data['ref_id'] : '',
            );
            if ( ! empty( $payload_data['additional_info']['invoices'] ) && is_array( $payload_data['additional_info']['invoices'] ) ) {
                foreach ( $payload_data['additional_info']['invoices'] as $inv ) {
                    if ( is_array( $inv ) && isset( $inv['number'] ) ) {
                        $number_candidates[] = $inv['number'];
                    }
                }
            }
            foreach ( $number_candidates as $num ) {
                if ( ! empty( $num ) && is_string( $num ) && preg_match( '/INV\/WC\/(\d+)/i', $num, $matches ) ) {
                    $order_id = (int) $matches[1];
                    break;
                }
            }
        }

        // Check customer id (e.g. WC-15095)
        if ( ! $order_id ) {
            $customer_id = '';
            if ( isset( $data['customer']['id'] ) ) {
                $customer_id = $data['customer']['id'];
            } elseif ( isset( $payload_data['customer']['id'] ) ) {
                $customer_id = $payload_data['customer']['id'];
            }
            if ( ! empty( $customer_id ) && preg_match( '/WC-(\d+)/i', $customer_id, $matches ) ) {
                $order_id = (int) $matches[1];
            }
        }

        // Fallback: search the raw JSON for our own invoice number format (INV/WC/<order>-<time>).
        // A loose "WC-<n>" match is not used: any text with that shape would pick an order.
        if ( ! $order_id && ! empty( $raw_input ) ) {
            if ( preg_match( '/INV\\\\?\/WC\\\\?\/(\d+)-\d+/i', $raw_input, $matches ) ) {
                $order_id = (int) $matches[1];
            }
        }

        // If this is a test payload from Paper.id where order does not exist
        if ( ! $order_id ) {
            Paper_ID_Helper::log( 'Callback Warning: Order ID tidak dapat diidentifikasi dari payload.', 'warning' );
            // Return 200 for generic test / webhook verification pings so Paper.id test button succeeds
            wp_send_json( array( 'status' => 'success', 'message' => 'Webhook received (No order matched)' ), 200 );
        }

        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            Paper_ID_Helper::log( "Callback Warning: Order #{$order_id} tidak ditemukan di database WooCommerce.", 'warning' );
            wp_send_json( array( 'status' => 'success', 'message' => "Order #{$order_id} not found" ), 200 );
        }

        if ( $this->id !== $order->get_payment_method() ) {
            Paper_ID_Helper::log( "Callback Ignored: Order #{$order_id} tidak memakai metode pembayaran Paper.id.", 'warning' );
            wp_send_json( array( 'status' => 'success', 'message' => 'Order not paid via Paper.id' ), 200 );
        }

        // Extract payment status. Only an explicit status counts: a callback without one changes nothing.
        $payment_status = '';
        if ( 'invoice_paid' === $event || 'invoice.paid' === $event ) {
            $payment_status = 'PAID';
        } else {
            foreach ( array( 'transaction_status', 'status', 'payment_status' ) as $key ) {
                if ( ! empty( $data[ $key ] ) && is_string( $data[ $key ] ) ) {
                    $payment_status = $data[ $key ];
                    break;
                }
                if ( ! empty( $invoice_data[ $key ] ) && is_string( $invoice_data[ $key ] ) ) {
                    $payment_status = $invoice_data[ $key ];
                    break;
                }
                if ( ! empty( $payload_data[ $key ] ) && is_string( $payload_data[ $key ] ) ) {
                    $payment_status = $payload_data[ $key ];
                    break;
                }
                if ( ! empty( $payment_info[ $key ] ) && is_string( $payment_info[ $key ] ) ) {
                    $payment_status = $payment_info[ $key ];
                    break;
                }
            }
        }

        if ( '' === $payment_status ) {
            Paper_ID_Helper::log( "Callback Ignored: status pembayaran tidak ada di payload untuk Order #{$order_id}.", 'warning' );
            wp_send_json( array( 'status' => 'success', 'message' => 'No payment status in payload' ), 200 );
        }

        $transaction_id = ! empty( $data['transaction_id'] ) ? sanitize_text_field( $data['transaction_id'] ) : ( ! empty( $payload_data['transaction_id'] ) ? sanitize_text_field( $payload_data['transaction_id'] ) : ( ! empty( $data['payment_id'] ) ? sanitize_text_field( $data['payment_id'] ) : ( ! empty( $payload_data['payment_id'] ) ? sanitize_text_field( $payload_data['payment_id'] ) : '' ) ) );

        if ( '' === $transaction_id && ! empty( $invoice_data['id'] ) && is_string( $invoice_data['id'] ) ) {
            $transaction_id = sanitize_text_field( $invoice_data['id'] );
        }
        if ( '' === $transaction_id && ! empty( $payload_data['ref_id'] ) && is_string( $payload_data['ref_id'] ) ) {
            $transaction_id = sanitize_text_field( $payload_data['ref_id'] );
        }

        // Amount paid according to the callback: the invoice amount, else the Payment In grand amount.
        $paid_amount = null;
        if ( isset( $invoice_data['amount'] ) && is_numeric( $invoice_data['amount'] ) ) {
            $paid_amount = (float) $invoice_data['amount'];
        } elseif ( isset( $payment_info['grand_amount'] ) && is_numeric( $payment_info['grand_amount'] ) ) {
            $paid_amount = (float) $payment_info['grand_amount'];
        }

        $wc_status = Paper_ID_Helper::map_status( $payment_status );

        Paper_ID_Helper::log( "Processing Callback for Order #{$order_id}. Paper Status: {$payment_status} -> WC Status: {$wc_status}", 'info' );

        // Channel the buyer actually paid with (payment_info.method + payment_info.channel), e.g. qris/qris,
        // bank_transfer/bni, credit_card/VISA, mitra_pembayaran_digital/tokopedia.
        $pay_method    = isset( $payment_info['method'] ) && is_string( $payment_info['method'] ) ? sanitize_text_field( $payment_info['method'] ) : '';
        $pay_channel   = isset( $payment_info['channel'] ) && is_string( $payment_info['channel'] ) ? sanitize_text_field( $payment_info['channel'] ) : '';
        $channel_label = Paper_ID_Helper::payment_channel_label( $pay_method, $pay_channel );
        if ( 'processing' === $wc_status && '' !== $channel_label ) {
            $order->update_meta_data( '_paper_id_payment_method', $pay_method );
            $order->update_meta_data( '_paper_id_payment_channel', $pay_channel );
            $order->update_meta_data( '_paper_id_payment_channel_label', $channel_label );
            $order->save();
        }

        // An invoice amount that differs from the order total is never auto-approved.
        $order_total = (int) round( (float) $order->get_total() );
        if ( 'processing' === $wc_status && null !== $paid_amount && abs( (int) round( $paid_amount ) - $order_total ) > 1 ) {
            $note = sprintf( __( 'Callback Paper.id menyatakan lunas, tetapi nominal invoice (Rp %1$s) tidak sama dengan total pesanan (Rp %2$s). Periksa manual di dashboard Paper.id.', 'paper-id-woocommerce' ), number_format( $paid_amount, 0, ',', '.' ), number_format( $order_total, 0, ',', '.' ) );
            Paper_ID_Helper::log( "Callback Hold: Order #{$order_id} nominal tidak cocok.", 'warning' );
            if ( ! $order->is_paid() ) {
                $order->update_status( 'on-hold', $note );
            }
            wp_send_json( array( 'status' => 'success', 'message' => 'Amount mismatch, order on hold' ), 200 );
        }

        if ( 'processing' === $wc_status ) {
            if ( ! $order->is_paid() ) {
                $order->payment_complete( $transaction_id );
                $order->add_order_note( sprintf( __( 'Pembayaran telah diverifikasi secara otomatis via Paper.id Webhook. Dibayar dengan: %1$s. Transaction ID: %2$s', 'paper-id-woocommerce' ), $channel_label ? $channel_label : '-', $transaction_id ? $transaction_id : '-' ) );
            }
        } elseif ( 'cancelled' === $wc_status ) {
            if ( $order->has_status( array( 'pending', 'on-hold' ) ) ) {
                $order->update_status( 'cancelled', __( 'Pembayaran Paper.id telah kedaluwarsa atau dibatalkan.', 'paper-id-woocommerce' ) );
            }
        } elseif ( 'failed' === $wc_status ) {
            if ( $order->has_status( array( 'pending', 'on-hold' ) ) ) {
                $order->update_status( 'failed', __( 'Pembayaran Paper.id gagal.', 'paper-id-woocommerce' ) );
            }
        }

        wp_send_json( array(
            'status'   => 'success',
            'message'  => 'Callback processed successfully',
            'order_id' => $order_id,
        ), 200 );
    }
}
