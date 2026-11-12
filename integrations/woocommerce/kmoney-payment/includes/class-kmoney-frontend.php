<?php
/**
 * Storefront output: "payable in KMoney" badge on the product page and the
 * "Registrati su KMoney" link for customers who don't have an account yet.
 *
 * @package KMoneyPayment
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kmoney_Frontend {

	/** @var array<int,bool> Prodotti per cui il badge e' gia' stato stampato in questa richiesta. */
	private static $printed = array();

	public static function init() {
		// Pagina prodotto: piu' punti di aggancio, perche' alcuni temi (es. WoodMart
		// con layout personalizzati) non eseguono tutti gli hook standard.
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_product_badge' ), 25 );
		add_action( 'woocommerce_before_add_to_cart_form', array( __CLASS__, 'render_product_badge' ), 5 );
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'render_product_badge' ), 5 );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'append_price_note' ), 99, 2 );
		add_action( 'wp_head', array( __CLASS__, 'print_badge_css_head' ) );
		add_shortcode( 'kmoney_badge', array( __CLASS__, 'shortcode_badge' ) );

		// Carrello e checkout (classici): % per riga + riepilogo KY / euro.
		add_filter( 'woocommerce_cart_item_name', array( __CLASS__, 'append_cart_item_note' ), 20, 3 );
		add_action( 'woocommerce_cart_totals_after_order_total', array( __CLASS__, 'render_split_row' ) );
		add_action( 'woocommerce_review_order_after_order_total', array( __CLASS__, 'render_split_row' ) );
	}

	/**
	 * @return array Gateway settings.
	 */
	private static function settings() {
		return get_option( 'woocommerce_kmoney_settings', array() );
	}

	private static function gateway_enabled() {
		$s = self::settings();
		return isset( $s['enabled'], $s['api_base_url'], $s['api_token'] )
			&& 'yes' === $s['enabled']
			&& '' !== $s['api_base_url']
			&& '' !== $s['api_token'];
	}

	/**
	 * URL di registrazione KMoney: impostazione dedicata, altrimenti derivato
	 * dall'URL base API (https://kmoney.example.com/api/v1 → /register).
	 *
	 * @return string
	 */
	public static function registration_url() {
		$s = self::settings();

		if ( ! empty( $s['registration_url'] ) ) {
			return $s['registration_url'];
		}

		if ( ! empty( $s['api_base_url'] ) ) {
			$base = preg_replace( '#/api/v\d+/?$#', '', rtrim( $s['api_base_url'], '/' ) );
			return $base . '/register';
		}

		return '';
	}

	/**
	 * Link "Non hai un conto? Registrati su KMoney" (stringa HTML, già escaped).
	 *
	 * @return string
	 */
	public static function registration_link_html() {
		$url = self::registration_url();
		if ( ! $url ) {
			return '';
		}
		return sprintf(
			'<a class="kmoney-register-link" href="%s" target="_blank" rel="noopener">%s</a>',
			esc_url( $url ),
			esc_html__( 'Non hai un conto? Registrati su KMoney', 'kmoney-payment' )
		);
	}

	/**
	 * Testo del badge per un prodotto, o '' se non va mostrato.
	 */
	private static function badge_label( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return array( '', 0 );
		}
		$pct = Kmoney_Percentages::for_product( $product );
		if ( $pct <= 0 ) {
			return array( '', 0 );
		}
		$label = ( 100 === $pct )
			? __( 'Pagabile al 100% in KMoney', 'kmoney-payment' )
			/* translators: %d: KY percentage */
			: sprintf( __( 'Pagabile al %d%% in KMoney', 'kmoney-payment' ), $pct );
		return array( $label, $pct );
	}

	private static function badge_enabled() {
		if ( ! self::gateway_enabled() ) {
			return false;
		}
		$s = self::settings();
		return ! ( isset( $s['show_product_badge'] ) && 'no' === $s['show_product_badge'] );
	}

	/**
	 * HTML del badge completo (pagina prodotto).
	 */
	private static function badge_html( $product ) {
		list( $label, $pct ) = self::badge_label( $product );
		if ( '' === $label ) {
			return '';
		}
		$is_full = ( 100 === $pct );
		ob_start();
		echo '<div class="kmoney-product-badge' . ( $is_full ? ' kmoney-product-badge--full' : '' ) . '">';
		echo '<span class="kmoney-product-badge__pill">' . esc_html( ( $is_full ? '★ ' : '✓ ' ) . $label ) . '</span> ';
		echo self::registration_link_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';
		return ob_get_clean();
	}

	/**
	 * Badge sulla pagina prodotto: "Pagabile in KMoney al X%".
	 * Agganciato a piu' hook: viene stampato una sola volta per prodotto.
	 */
	public static function render_product_badge() {
		if ( ! self::badge_enabled() ) {
			return;
		}
		global $product;
		if ( ! $product instanceof WC_Product || isset( self::$printed[ $product->get_id() ] ) ) {
			return;
		}
		$html = self::badge_html( $product );
		if ( '' === $html ) {
			return;
		}
		self::$printed[ $product->get_id() ] = true;
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Shortcode [kmoney_badge] (opzionale id="123") per i temi/page builder
	 * che non usano gli hook standard.
	 */
	public static function shortcode_badge( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'kmoney_badge' );
		if ( ! self::badge_enabled() ) {
			return '';
		}
		$product = $atts['id'] ? wc_get_product( (int) $atts['id'] ) : ( isset( $GLOBALS['product'] ) ? $GLOBALS['product'] : null );
		return self::badge_html( $product );
	}

	/**
	 * Riga sotto il prezzo (catalogo e pagina prodotto): funziona con qualunque
	 * tema, perche' il prezzo e' sempre stampato da get_price_html().
	 */
	public static function append_price_note( $price_html, $product ) {
		if ( is_admin() || is_cart() || is_checkout() || ! self::badge_enabled() ) {
			return $price_html;
		}
		list( $label, $pct ) = self::badge_label( $product );
		if ( '' === $label ) {
			return $price_html;
		}
		return $price_html . '<span class="kmoney-price-note' . ( 100 === $pct ? ' kmoney-price-note--full' : '' ) . '">' .
			esc_html( ( 100 === $pct ? '★ ' : '✓ ' ) . $label ) . '</span>';
	}

	/**
	 * Carrello / checkout: sotto il nome di ogni riga.
	 */
	public static function append_cart_item_note( $name, $cart_item, $cart_item_key ) {
		if ( ! self::badge_enabled() || empty( $cart_item['data'] ) ) {
			return $name;
		}
		list( $label ) = self::badge_label( $cart_item['data'] );
		if ( '' === $label ) {
			return $name;
		}
		return $name . '<br><span class="kmoney-price-note">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Riga nei totali di carrello e checkout: quota in KY e resto in euro.
	 */
	public static function render_split_row() {
		if ( ! self::gateway_enabled() || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$split = Kmoney_Percentages::split_for_cart( WC()->cart );
		if ( $split['ky_cents'] <= 0 ) {
			return;
		}
		$ky = Kmoney_Percentages::format_ky( $split['ky_cents'] );
		echo '<tr class="kmoney-split-row"><th>' . esc_html__( 'Pagabile in KMoney', 'kmoney-payment' ) . '</th><td data-title="' . esc_attr__( 'Pagabile in KMoney', 'kmoney-payment' ) . '">';
		echo '<strong>' . esc_html( $ky ) . ' KY</strong>';
		if ( $split['mixed'] ) {
			echo '<br><small>' . sprintf(
				/* translators: %s: residual amount in euro */
				esc_html__( 'Il resto (%s) con un altro metodo di pagamento.', 'kmoney-payment' ),
				wp_kses_post( wc_price( $split['eur_residual'] ) )
			) . '</small>';
		}
		echo '</td></tr>';
	}

	public static function print_badge_css_head() {
		if ( self::badge_enabled() ) {
			self::print_badge_css_once();
		}
	}

	private static function print_badge_css_once() {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		?>
		<style>
			.kmoney-product-badge { margin: .5em 0 1em; display: flex; align-items: center; gap: .75em; flex-wrap: wrap; }
			.kmoney-product-badge__pill {
				display: inline-block; padding: .25em .85em; border-radius: 999px;
				font-size: .85em; font-weight: 600; letter-spacing: .01em;
				background: #eef4ff; color: #1d4ed8; border: 1px solid #bfd3ff;
			}
			.kmoney-product-badge--full .kmoney-product-badge__pill {
				background: linear-gradient(135deg, #fdf6e3, #f7e6b5); color: #7a5b00; border-color: #e3c96f;
			}
			.kmoney-price-note { display: block; margin-top: .25em; font-size: .75em; font-weight: 600; color: #1d4ed8; }
			.kmoney-price-note--full { color: #7a5b00; }
			.kmoney-register-link { font-size: .85em; text-decoration: underline; opacity: .85; }
		</style>
		<?php
	}
}
