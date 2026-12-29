<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The settings and their page.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * One option holds all the settings.
 */
class Owark_Settings {

	const OPTION = 'owark_settings';

	/**
	 * Settings of a site that saved none.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'post_types'     => array( 'post', 'page' ),
			'comments'       => false,
			'comment_author' => false,
			'capture'        => false,
			'excluded'       => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'socket'         => '/run/owark/owark.sock',
		);
	}

	/**
	 * The settings in force.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * The content types a site may choose.
	 *
	 * @return array Name => label.
	 */
	public static function choosable_types() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $type ) {
			if ( 'attachment' !== $name ) {
				$types[ $name ] = $type->labels->name;
			}
		}
		return $types;
	}

	/**
	 * Cleans what the form sends. An unchecked box sends nothing.
	 *
	 * @param mixed $input Submitted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$types = isset( $input['post_types'] ) ? array_map( 'sanitize_key', (array) $input['post_types'] ) : array();

		$excluded = array_map( 'trim', explode( "\n", (string) ( $input['excluded'] ?? '' ) ) );
		$excluded = array_filter( array_map( 'sanitize_text_field', $excluded ) );

		$socket = sanitize_text_field( (string) ( $input['socket'] ?? '' ) );
		if ( '' === $socket || '/' !== $socket[0] ) {
			$socket = self::defaults()['socket'];
		}

		return array(
			'post_types'     => array_values( array_intersect( $types, array_keys( self::choosable_types() ) ) ),
			'comments'       => ! empty( $input['comments'] ),
			'comment_author' => ! empty( $input['comment_author'] ),
			'capture'        => ! empty( $input['capture'] ),
			'excluded'       => implode( "\n", array_unique( $excluded ) ),
			'socket'         => $socket,
		);
	}

	/**
	 * Declares the option to the Settings API, which checks nonce and capability.
	 */
	public static function register() {
		register_setting(
			'owark',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	/**
	 * Adds the page under Settings.
	 */
	public static function add_page() {
		add_options_page( __( 'owark', 'owark' ), __( 'owark', 'owark' ), 'manage_options', 'owark', array( __CLASS__, 'render_page' ) );
	}

	/**
	 * Prints the page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::get();
		$name     = self::OPTION;
		$counts   = Owark_Queue::counts();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'owark: the Open Web Archive', 'owark' ); ?></h1>
			<p>
				<?php
				/* translators: %d: number of addresses. */
				echo esc_html( sprintf( _n( '%d address to archive.', '%d addresses to archive.', $counts['links'], 'owark' ), $counts['links'] ) );
				foreach ( Owark_Queue::states() as $state => $number ) {
					echo ' ' . esc_html( $state . ': ' . $number . '.' );
				}
				?>
			</p>
			<?php if ( get_option( Owark_Runner::PROBLEM ) ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( get_option( Owark_Runner::PROBLEM ) ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'owark' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Capture', 'owark' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[capture]" value="1" <?php checked( $settings['capture'] ); ?>>
								<?php esc_html_e( 'Capture the pages, a few every fifteen minutes', 'owark' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Archive the links of', 'owark' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( self::choosable_types() as $type => $label ) : ?>
									<label>
										<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[post_types][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, $settings['post_types'], true ) ); ?>>
										<?php echo esc_html( $label ); ?>
									</label><br>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Comments', 'owark' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[comments]" value="1" <?php checked( $settings['comments'] ); ?>>
								<?php esc_html_e( 'Archive the links of published comments', 'owark' ); ?>
							</label><br>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[comment_author]" value="1" <?php checked( $settings['comment_author'] ); ?>>
								<?php esc_html_e( 'Also the address commenters give for their site', 'owark' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'These addresses are chosen by your visitors. Only approved comments are read.', 'owark' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="owark-excluded"><?php esc_html_e( 'Never archived', 'owark' ); ?></label></th>
						<td>
							<textarea id="owark-excluded" name="<?php echo esc_attr( $name ); ?>[excluded]" rows="6" class="large-text code"><?php echo esc_textarea( $settings['excluded'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One per line: a domain (with its subdomains), or the beginning of an address starting with http.', 'owark' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="owark-socket"><?php esc_html_e( 'Socket of the capture service', 'owark' ); ?></label></th>
						<td><input type="text" id="owark-socket" name="<?php echo esc_attr( $name ); ?>[socket]" value="<?php echo esc_attr( $settings['socket'] ); ?>" class="regular-text code"></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<p>
				<?php esc_html_e( 'A change applies to what is published or edited from now on. For the existing contents, run:', 'owark' ); ?>
				<code>wp owark links collect</code>
			</p>
		</div>
		<?php
	}
}
