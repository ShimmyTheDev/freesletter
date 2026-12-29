<?php
/**
 * CSV import and export.
 *
 * @package Freesletter
 */

namespace Freesletter;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes subscriber files.
 */
final class Importer {

	/**
	 * Import a CSV file with a header row: email, first_name, last_name.
	 *
	 * Without a consent source everyone is imported as pending and asked to confirm. People
	 * who unsubscribed or bounced are never brought back.
	 *
	 * @param string $file    Path.
	 * @param int[]  $lists   Lists to add people to.
	 * @param string $consent How these people gave consent; '' to ask them by email.
	 * @return array|\WP_Error Counts: added, updated, skipped, invalid.
	 */
	public static function import( string $file, array $lists, string $consent ) {
		$handle = fopen( $file, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Reads an upload line by line.
		if ( ! $handle ) {
			return new \WP_Error( 'freesletter_file', __( 'The file could not be read.', 'freesletter' ) );
		}
		$first     = (string) fgets( $handle );
		$separator = substr_count( $first, ';' ) > substr_count( $first, ',' ) ? ';' : ( str_contains( $first, "\t" ) ? "\t" : ',' );
		$header    = array_map(
			static fn( $h ) => str_replace( array( ' ', '-' ), '_', strtolower( trim( (string) $h ) ) ),
			str_getcsv( trim( preg_replace( '/^\xEF\xBB\xBF/', '', $first ) ), $separator, '"', '\\' )
		);
		$columns   = array();
		foreach ( array(
			'email'      => array( 'email', 'e_mail', 'email_address' ),
			'first_name' => array( 'first_name', 'firstname', 'name', 'imię', 'imie' ),
			'last_name'  => array( 'last_name', 'lastname', 'surname', 'nazwisko' ),
		) as $field => $names ) {
			$found = array_values( array_intersect( $names, $header ) );
			if ( $found ) {
				$columns[ $field ] = array_search( $found[0], $header, true );
			}
		}
		if ( ! isset( $columns['email'] ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return new \WP_Error( 'freesletter_header', __( 'The first row must have a column named "email".', 'freesletter' ) );
		}

		$counts = array_fill_keys( array( 'added', 'updated', 'skipped', 'invalid' ), 0 );
		$status = '' === $consent ? 'pending' : 'confirmed';
		while ( true ) {
			$row = fgetcsv( $handle, 0, $separator, '"', '\\' );
			if ( false === $row ) {
				break;
			}
			if ( array( null ) === $row ) {
				continue;
			}
			$row   = array_map( static fn( $v ) => sanitize_text_field( wp_check_invalid_utf8( (string) $v, true ) ), $row );
			$email = Subscribers::normalize( $row[ $columns['email'] ] ?? '' );
			if ( ! is_email( $email ) || strlen( $email ) > 190 ) {
				++$counts['invalid'];
				continue;
			}
			$old = Subscribers::find_by_email( $email );
			if ( $old && in_array( $old->status, array( 'unsubscribed', 'bounced' ), true ) ) {
				++$counts['skipped'];
				continue;
			}
			if ( $old ) {
				// Only add lists. A pending person still has to confirm by email.
				$added = Subscribers::add_lists( (int) $old->id, $lists, 'confirmed' === $old->status ? 'active' : 'pending' );
				if ( $added ) {
					Consent::log( (int) $old->id, 'import', $consent, 'import' );
				}
				++$counts[ $added ? 'updated' : 'skipped' ];
				continue;
			}
			$id = Subscribers::insert(
				$email,
				array(
					'first_name' => $row[ $columns['first_name'] ?? -1 ] ?? '',
					'last_name'  => $row[ $columns['last_name'] ?? -1 ] ?? '',
				),
				$status,
				'import'
			);
			Subscribers::add_lists( $id, $lists, 'confirmed' === $status ? 'active' : 'pending' );
			Consent::log( $id, 'import', $consent, 'import' );
			++$counts['added'];
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( 'pending' === $status && $counts['added'] ) {
			Queue::ask_imported();
		}
		return $counts;
	}

	/**
	 * Write subscribers as CSV.
	 *
	 * @param resource $handle Where to write.
	 * @param array    $filter Same filters as Subscribers::query().
	 */
	public static function export( $handle, array $filter = array() ): void {
		$names = wp_list_pluck( Lists::all(), 'name', 'id' );
		fputcsv( $handle, array( 'email', 'first_name', 'last_name', 'status', 'lists', 'source', 'signed_up_utc', 'confirmed_utc' ), ',', '"', '\\' );
		$offset = 0;
		do {
			list( $rows ) = Subscribers::query(
				$filter + array(
					'limit'  => 500,
					'offset' => $offset,
					'order'  => 'asc',
				)
			);
			foreach ( $rows as $row ) {
				$lists = implode( ' | ', array_intersect_key( $names, array_flip( Subscribers::list_ids( (int) $row->id ) ) ) );
				$line  = array( $row->email, $row->first_name, $row->last_name, $row->status, $lists, $row->source, $row->created_at, (string) $row->confirmed_at );
				// Spreadsheets run cells that start with these characters as formulas.
				fputcsv( $handle, array_map( static fn( $v ) => preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v, $line ), ',', '"', '\\' );
			}
			$offset += 500;
		} while ( $rows );
	}
}
