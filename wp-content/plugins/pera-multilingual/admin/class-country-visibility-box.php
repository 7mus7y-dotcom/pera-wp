<?php
defined( 'ABSPATH' ) || exit;

final class Pera_ML_Country_Visibility_Box {
	public function hooks() {
		add_action( 'add_meta_boxes', array( $this, 'boxes' ) );
		add_action( 'save_post', array( $this, 'save' ), 10, 2 );
	}

	public function boxes() {
		add_meta_box( 'pera-country-visibility', 'Geographical visibility', array( $this, 'render' ), Pera_ML_Country_Visibility::TYPES, 'side', 'high' );
	}

	public function render( $post ) {
		$raw = get_post_meta( $post->ID, Pera_ML_Country_Visibility::META, true );
		$rule = json_decode( (string) $raw, true );
		$mode = $rule['mode'] ?? 'worldwide';
		$selected = (array) ( $rule['countries'] ?? array() );
		$labels = require dirname( __DIR__ ) . '/config/visibility-countries.php';
		$geo = new Pera_ML_Geo_Redirect( Pera_ML_Plugin::instance()->registry(), Pera_ML_Plugin::instance()->router() );
		$country = $geo->country();
		?>
		<div id="pera-country-control">
			<label for="pera-country-mode">Applies to all languages</label>
			<select id="pera-country-mode" class="widefat" name="pera_country_mode">
				<?php foreach ( array( 'worldwide' => 'Worldwide', 'only' => 'Selected countries only', 'exclude' => 'Exclude selected countries' ) as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $mode, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php if ( 'page' === $post->post_type ) : ?>
				<p class="description">Child pages have their own visibility settings.</p>
			<?php endif; ?>
			<div id="pera-country-list">
				<p><input class="widefat" type="search" aria-label="Search countries" placeholder="Search countries or codes" autocomplete="off"></p>
				<div style="max-height:175px;overflow:auto" tabindex="0" role="group" aria-label="Countries">
					<?php foreach ( $labels as $code => $label ) : ?>
						<label style="display:block;padding:3px 0"><input type="checkbox" name="pera_countries[]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, $selected, true ) ); ?>> <?php echo esc_html( $label . ' (' . $code . ')' ); ?></label>
					<?php endforeach; ?>
				</div>
				<p aria-live="polite"></p>
				<p class="description">Unidentified locations are blocked. Administrators and employees can still view this content.</p>
				<p>Detected location: <strong><?php echo esc_html( $labels[ $country ] ?? 'Unknown' ); ?></strong></p>
			</div>
			<p><label><input type="checkbox" name="pera_nosnippet" value="1" <?php checked( '1', get_post_meta( $post->ID, '_pera_nosnippet', true ) ); ?>> Suppress search snippets worldwide</label></p>
			<?php wp_nonce_field( 'pera_country_' . $post->ID, 'pera_country_nonce', false ); ?>
		</div>
		<script>
		(function () {
			const mode = document.getElementById('pera-country-mode');
			const panel = document.getElementById('pera-country-list');
			const search = panel.querySelector('input[type=search]');
			const labels = Array.from(panel.querySelectorAll('label'));
			function update() {
				panel.hidden = mode.value === 'worldwide';
				const chosen = labels.filter(label => label.querySelector('input').checked);
				panel.querySelector('[aria-live]').textContent = chosen.length
					? 'Selected: ' + chosen.map(label => label.textContent.trim()).join(', ')
					: 'Select at least one country. An empty restricted list blocks all visitors except staff.';
			}
			mode.addEventListener('change', update);
			panel.addEventListener('change', update);
			search.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
			search.addEventListener('input', () => {
				const key = search.value.toLowerCase().trim();
				labels.forEach(label => { label.style.display = label.textContent.toLowerCase().includes(key) ? 'block' : 'none'; });
			});
			update();
		})();
		</script>
		<?php
	}

	public function save( $id, $post ) {
		if ( ! in_array( $post->post_type, Pera_ML_Country_Visibility::TYPES, true )
			|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $id )
			|| ! isset( $_POST['pera_country_nonce'], $_POST['pera_country_mode'] )
			|| ! is_string( $_POST['pera_country_nonce'] )
			|| ! wp_verify_nonce( wp_unslash( $_POST['pera_country_nonce'] ), 'pera_country_' . $id )
			|| ! current_user_can( 'edit_post', $id ) ) return;

		$mode = $_POST['pera_country_mode'];
		if ( 'worldwide' === $mode ) {
			delete_post_meta( $id, Pera_ML_Country_Visibility::META );
		} elseif ( in_array( $mode, array( 'only', 'exclude' ), true ) ) {
			$labels = require dirname( __DIR__ ) . '/config/visibility-countries.php';
			$codes = array();
			foreach ( (array) ( $_POST['pera_countries'] ?? array() ) as $code ) {
				if ( ! is_string( $code ) || ! isset( $labels[ $code ] ) ) return;
				$codes[ $code ] = true;
			}
			$rule = array( 'mode' => $mode, 'countries' => array_keys( $codes ) );
			update_post_meta( $id, Pera_ML_Country_Visibility::META, wp_json_encode( $rule ) );
		} else {
			return;
		}
		if ( '1' === ( $_POST['pera_nosnippet'] ?? '' ) ) update_post_meta( $id, '_pera_nosnippet', '1' );
		else delete_post_meta( $id, '_pera_nosnippet' );
	}
}
