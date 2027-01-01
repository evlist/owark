<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Takes in the copies of the 2011 plugin. Only on the branch of that migration,
 * with tools/import-2011/ which converts them.
 *
 * @package owark
 */

defined( 'ABSPATH' ) || exit;

/**
 * The copies of the 2011 plugin.
 */
class Owark_Import_CLI {

	/**
	 * Writes what is to be converted, one line of JSON for each copy. The old
	 * table is only read.
	 *
	 * @subcommand list
	 */
	public function manifest() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, url, arc_date, arc_location, encoding, status FROM %i ORDER BY arc_date, id', $wpdb->prefix . 'owark' ) );
		foreach ( $rows as $row ) {
			if ( ! $row->arc_location || ! $row->arc_date ) {
				continue;
			}
			WP_CLI::line(
				wp_json_encode(
					array(
						'id'       => (int) $row->id,
						'url'      => $row->url,
						// WordPress kept these dates in UTC.
						'date'     => str_replace( ' ', 'T', $row->arc_date ) . 'Z',
						'location' => $row->arc_location,
						'encoding' => $row->encoding,
						'status'   => $row->status,
					),
					JSON_UNESCAPED_SLASHES
				)
			);
		}
	}

	/**
	 * Stores the converted copies and attaches them to their links. Collect the
	 * links first.
	 *
	 * ## OPTIONS
	 *
	 * <directory>
	 * : Where convert.sh wrote.
	 *
	 * [--dry-run]
	 * : Only tell what would be done.
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Options.
	 */
	public function run( $args, $assoc ) {
		$dry_run = (bool) WP_CLI\Utils\get_flag_value( $assoc, 'dry-run', false );
		$copies  = array();
		foreach ( (array) glob( rtrim( $args[0], '/' ) . '/*.tar' ) as $path ) {
			$files = Owark_Tar::files( file_get_contents( $path ) );
			$meta  = json_decode( $files['meta.json'] ?? '', true );
			if ( is_array( $meta ) ) {
				$copies[ $path ] = $meta['date'] . ' ' . basename( $path );
			} else {
				WP_CLI::warning( "Not an archive: $path" );
			}
		}
		// The oldest first: without an article of its own, the last one stored is shown.
		asort( $copies );
		$counts = array(
			'stored'              => 0,
			'already there'       => 0,
			'no article cites it' => 0,
			'failed'              => 0,
		);
		$links  = array();
		foreach ( array_keys( $copies ) as $path ) {
			$files  = Owark_Tar::files( file_get_contents( $path ) );
			$result = $this->take( $files, json_decode( $files['meta.json'], true ), $dry_run, $cited, $link_id );
			if ( $link_id ) {
				$links[ $link_id ] = true;
			}
			++$counts[ $result ];
			$counts['no article cites it'] += (int) ( ! $cited && 'failed' !== $result );
		}
		// Once all the copies of a link are there, each article gets its own.
		if ( ! $dry_run ) {
			array_map( array( $this, 'attach' ), array_keys( $links ) );
		}
		foreach ( $counts as $label => $number ) {
			WP_CLI::log( "$label\t$number" );
		}
		WP_CLI::success( $dry_run ? 'Dry run: nothing changed.' : 'Run it again: nothing should be stored.' );
	}

	/**
	 * One copy.
	 *
	 * @param array     $files   Files of the archive.
	 * @param array     $meta    Its metadata.
	 * @param bool      $dry_run Nothing is written.
	 * @param bool|null $cited   Set to whether an article cites the address.
	 * @param int|null  $link_id Set to the link of a copy which is stored.
	 * @return string What happened, a key of the report.
	 */
	private function take( array $files, array $meta, $dry_run, &$cited, &$link_id ) {
		global $wpdb;
		$cited   = false;
		$link_id = 0;
		$url     = Owark_Links::accept( (string) $meta['requested'], '' );
		if ( null === $url || ( ! isset( $files['page.html.gz'] ) && ! isset( $files['document.pdf'] ) ) ) {
			WP_CLI::warning( 'Not an address or not a copy: ' . $meta['requested'] );
			return 'failed';
		}
		$link     = Owark_Checks::find( $url );
		$articles = $link ? Owark_Checks::articles( $link->id ) : array();
		$cited    = (bool) $articles;
		$captured = gmdate( 'Y-m-d H:i:s', Owark_Captures::date_of( $meta ) );
		$capture  = $link ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE link_id = %d AND captured = %s AND file <> %s', Owark_Captures::table(), $link->id, $captured, '' ) ) : 0;
		$result   = $capture ? 'already there' : 'stored';
		if ( $dry_run ) {
			return $result;
		}
		if ( ! $link ) {
			$wpdb->insert(
				Owark_Queue::links_table(),
				array(
					'url_hash' => hash( 'sha256', $url ),
					'url'      => $url,
					'site'     => Owark_Links::site( $url ),
					'created'  => current_time( 'mysql', true ),
				)
			);
			$link = Owark_Checks::find( $url );
		}
		if ( ! $capture ) {
			$file = isset( $files['page.html.gz'] )
				? Owark_Storage::write( $url, $files['page.html.gz'], $meta, $files['thumb.jpg'] ?? null )
				: Owark_Storage::write_document( $url, $files['document.pdf'], $meta );
			if ( is_wp_error( $file ) ) {
				WP_CLI::warning( "$url: " . $file->get_error_message() );
				return 'failed';
			}
			$target = (object) array(
				'link_id'  => $link->id,
				'post_id'  => $articles[0] ?? 0,
				'attempts' => 0,
				'url'      => $url,
			);
			Owark_Captures::record( $target, $meta, $file );
			$capture = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE file = %s', Owark_Captures::table(), $file ) );
		}
		$link_id = (int) $link->id;
		return $result;
	}

	/**
	 * Gives each article citing a link the copy made closest to its publication:
	 * the most like the page it was citing.
	 *
	 * @param int $link_id Link.
	 */
	private function attach( $link_id ) {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i t INNER JOIN %i p ON p.ID = t.post_id SET t.state = %s, t.attempts = 0, t.next_try = NULL,
					t.capture_id = (SELECT c.id FROM %i c WHERE c.link_id = t.link_id AND c.file <> %s
						ORDER BY ABS(TIMESTAMPDIFF(SECOND, c.captured, p.post_date_gmt)), c.captured LIMIT 1)
					WHERE t.link_id = %d',
				Owark_Queue::targets_table(),
				$wpdb->posts,
				Owark_Queue::STATE_ARCHIVED,
				Owark_Captures::table(),
				'',
				$link_id
			)
		);
	}
}
