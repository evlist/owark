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
	const PAGE   = 'owark';

	/**
	 * Settings of a site that saved none.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'post_types'      => array( 'post', 'page' ),
			'comments'        => false,
			'comment_author'  => false,
			'capture'         => false,
			'any_certificate' => false,
			'check'           => false,
			'display'         => false,
			'check_answers'   => 30,
			'check_failing'   => 7,
			'check_broken'    => 30,
			'broken_after'    => 4,
			'excluded'        => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'socket'          => '/run/owark/owark.sock',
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
	 * The numbers of the link checker.
	 *
	 * @return array Key => label, default, most.
	 */
	public static function intervals() {
		return array(
			'check_answers' => array( __( 'days between the checks of a link which answers', 'owark' ), 30, 365 ),
			'check_failing' => array( __( 'days between the checks of a link which fails', 'owark' ), 7, 365 ),
			'check_broken'  => array( __( 'days between the checks of a broken link', 'owark' ), 30, 365 ),
			'broken_after'  => array( __( 'failures in a row after which a link is broken', 'owark' ), 4, 20 ),
		);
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

		$numbers = array();
		foreach ( self::intervals() as $key => $label ) {
			$value           = (int) ( $input[ $key ] ?? 0 );
			$numbers[ $key ] = $value < 1 ? $label[1] : min( $value, $label[2] );
		}

		return $numbers + array(
			'check'           => ! empty( $input['check'] ),
			'display'         => ! empty( $input['display'] ),
			'post_types'      => array_values( array_intersect( $types, array_keys( self::choosable_types() ) ) ),
			'comments'        => ! empty( $input['comments'] ),
			'comment_author'  => ! empty( $input['comment_author'] ),
			'capture'         => ! empty( $input['capture'] ),
			'any_certificate' => ! empty( $input['any_certificate'] ),
			'excluded'        => implode( "\n", array_unique( $excluded ) ),
			'socket'          => $socket,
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
	 * Prints the page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::get();
		$name     = self::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'owark: settings', 'owark' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'owark' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Capture', 'owark' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[capture]" value="1" <?php checked( $settings['capture'] ); ?>>
								<?php esc_html_e( 'Capture the pages, in the background', 'owark' ); ?>
							</label><br>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[any_certificate]" value="1" <?php checked( $settings['any_certificate'] ); ?>>
								<?php esc_html_e( 'Also the pages whose certificate cannot be verified', 'owark' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Their copies say so. Those of a certificate for another name are doubtful: readers do not see them until you validate them.', 'owark' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Link checker', 'owark' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[check]" value="1" <?php checked( $settings['check'] ); ?>>
								<?php esc_html_e( 'Check the links, in the background', 'owark' ); ?>
							</label>
							<?php foreach ( self::intervals() as $key => $label ) : ?>
								<p><label>
									<input type="number" min="1" max="<?php echo esc_attr( $label[2] ); ?>" class="small-text" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $settings[ $key ] ); ?>">
									<?php echo esc_html( $label[0] ); ?>
								</label></p>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Readers', 'owark' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[display]" value="1" <?php checked( $settings['display'] ); ?>>
								<?php esc_html_e( 'Show the state of the links, and the copies', 'owark' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'The copies become public: everybody can read them, and a broken link leads to its copy.', 'owark' ); ?></p>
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
			<p><?php esc_html_e( 'A change applies to what is published or edited from now on. For the existing contents, collect the links from owark > Tools.', 'owark' ); ?></p>
		</div>
		<?php
	}
}
