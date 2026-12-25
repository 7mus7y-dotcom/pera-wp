<?php

final class Pera_Currency_Assets {
	public static function bootstrap() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		// Keep the dependency handle so the theme selector runs after the runtime.
		wp_register_script( 'pera-currency', false, array(), null, true );
		wp_register_style( 'pera-currency', plugins_url( 'assets/css/currency.css', PERA_CURRENCY_FILE ), array(), (string) filemtime( PERA_CURRENCY_DIR . 'assets/css/currency.css' ) );
	}

	public static function config() {
		$snapshot = Pera_Currency_Rates::snapshot();
		$usable   = in_array( Pera_Currency_Rates::state( $snapshot ), array( 'fresh', 'stale' ), true );
		$supported = Pera_Currency_Rates::supported();
		$config = array(
			'base' => 'USD', 'selected' => 'USD', 'supported' => $supported,
			'rates' => $usable ? $snapshot['rates'] : array( 'USD' => 1.0 ),
			'rounding' => array( 'USD' => 1, 'EUR' => 1000, 'GBP' => 1000, 'CNY' => 1000 ),
			'asOf' => $usable ? $snapshot['provider_date'] : null,
			'snapshotId' => $usable ? $snapshot['snapshot_id'] : null,
			'state' => Pera_Currency_Rates::state( $snapshot ),
			'storageKey' => Pera_Currency_Preference::STORAGE_KEY,
		);
		$config['toast'] = array(
			'unavailable' => array(
				'title' => self::ui_text( 'Exchange rates unavailable', 'plugin.pera_currency.toast.title_unavailable' ),
				'body'  => self::ui_text( 'Prices are still in USD. Please try again later.', 'plugin.pera_currency.toast.body_unavailable' ),
			),
			'USD' => array(
				'title' => self::ui_text( 'Currency changed to USD', 'plugin.pera_currency.toast.title_usd' ),
				'body'  => self::ui_text( 'Prices are now displayed in US dollars.', 'plugin.pera_currency.toast.body_usd' ),
			),
			'EUR' => array(
				'title' => self::ui_text( 'Currency changed to EUR', 'plugin.pera_currency.toast.title_eur' ),
				'body'  => self::ui_text( 'Prices are now displayed in euros.', 'plugin.pera_currency.toast.body_eur' ),
			),
			'GBP' => array(
				'title' => self::ui_text( 'Currency changed to GBP', 'plugin.pera_currency.toast.title_gbp' ),
				'body'  => self::ui_text( 'Prices are now displayed in British pounds.', 'plugin.pera_currency.toast.body_gbp' ),
			),
			'CNY' => array(
				'title' => self::ui_text( 'Currency changed to CNY', 'plugin.pera_currency.toast.title_cny' ),
				'body'  => self::ui_text( 'Prices are now displayed in Chinese yuan.', 'plugin.pera_currency.toast.body_cny' ),
			),
		);
		return $config;
	}

	private static function ui_text( $source, $key ) {
		return function_exists( 'pera_ml_ui' ) ? pera_ml_ui( $source, $key ) : $source;
	}

	public static function enqueue() {
		static $enqueued = false;
		if ( $enqueued ) return;
		$enqueued = true;
		self::register();
		wp_enqueue_script( 'pera-currency' );
		wp_enqueue_style( 'pera-currency' );
		// Serve the small runtime from the installed plugin in the same response
		// as its configuration. A separate public plugin asset URL is not required.
		$config = wp_json_encode( self::config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		$path = PERA_CURRENCY_DIR . 'assets/js/currency.js';
		$runtime = is_readable( $path ) ? file_get_contents( $path ) : false;
		$script = 'window.PeraCurrencyConfig=' . ( $config ?: '{}' ) . ';';
		if ( $runtime ) {
			$script .= "\n" . $runtime;
		} else {
			error_log( 'Pera Currency: assets/js/currency.js is missing or unreadable.' );
		}
		wp_add_inline_script( 'pera-currency', $script, 'before' );
	}
}
