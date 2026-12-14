<?php
if (!defined('ABSPATH')) exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class CCIP_Blocks_Payment extends AbstractPaymentMethodType {
    protected $name = 'ccip_bank';
    private $gateway;

    public function initialize() {
        $this->settings = (array) get_option('woocommerce_ccip_bank_settings', array());
        $gateways = WC()->payment_gateways()->payment_gateways();
        $this->gateway = isset($gateways['ccip_bank']) ? $gateways['ccip_bank'] : null;
    }
    public function is_active() {
        return $this->gateway && $this->gateway->is_available();
    }
    public function get_payment_method_script_handles() {
        wp_register_script(
            'ccip-block-checkout',
            CCIP_URL . 'assets/block-checkout.js',
            array('wc-blocks-registry','wc-settings','wp-element','wp-html-entities'),
            CCIP_VERSION,
            true
        );
        wp_enqueue_style('ccip-checkout', CCIP_URL . 'assets/checkout.css', array(), CCIP_VERSION);
        wp_enqueue_style('ccip-block-checkout', CCIP_URL . 'assets/block-checkout.css', array('ccip-checkout'), CCIP_VERSION);
        return array('ccip-block-checkout');
    }
    public function get_payment_method_data() {
        $cards = CCIP_App::bank_cards();
        $data_cards = array();
        if (!empty($cards[0])) {
            $card = $cards[0];
            $slug = isset($card['bank_slug']) ? sanitize_key($card['bank_slug']) : 'custom';
            $url = '';
            foreach (array('png','svg','jpg','jpeg','webp') as $ext) {
                if (file_exists(CCIP_DIR.'assets/bank-bg/'.$slug.'.'.$ext)) {
                    $url = CCIP_URL.'assets/bank-bg/'.$slug.'.'.$ext;
                    break;
                }
            }
            $data_cards[] = array(
                'bank' => (string) ($card['bank'] ?? ''),
                'holder' => (string) ($card['holder'] ?? ''),
                'number' => (string) ($card['number'] ?? ''),
                'iban' => (string) ($card['iban'] ?? ''),
                'image' => esc_url_raw($url),
                'slug' => $slug,
            );
        }
        return array(
            'title' => $this->gateway ? (string) $this->gateway->title : CCIP_App::t('کارت به کارت','Bank transfer'),
            'description' => $this->gateway ? (string) $this->gateway->description : '',
            'cards' => $data_cards,
            'ajax' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ccip_checkout'),
            'lang' => CCIP_App::en() ? 'en' : 'fa',
            'supports' => array('products'),
        );
    }
}
