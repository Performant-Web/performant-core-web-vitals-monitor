<?php
/**
 * WP-CLI: wp performant-vitals (SPEC F8).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor;

use DateTimeImmutable;
use Performant\CoreWebVitalsMonitor\Admin\Names;
use Performant\CoreWebVitalsMonitor\Changes\Log;
use Performant\CoreWebVitalsMonitor\Crux\Client;
use Performant\CoreWebVitalsMonitor\Crux\Routes;

/**
 * Prints the same figures as the screen. A shell user is the owner, so there is no capability check.
 * Exit codes: 0 finished, 1 a table is missing, the network was cleaned, or a Google call failed, 2 a wrong argument.
 */
final class Cli {

	const CHANGE_COLUMNS = array(
		'happened',
		'day',
		'kind',
		'subject',
		'slug',
		'name',
		'from',
		'to',
		'found',
		'result',
	);

	const COLUMNS = array(
		'key',
		'template',
		'url',
		'visits',
		'lcp_p75',
		'lcp_rating',
		'lcp_flag',
		'inp_p75',
		'inp_rating',
		'inp_flag',
		'cls_p75',
		'cls_rating',
		'cls_flag',
	);

	/**
	 * Show the plugin's diagnostics as a table.
	 *
	 * ## EXAMPLES
	 *
	 *     wp performant-vitals status
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 */
	public function status( $args = array(), $assoc_args = array() ): void {
		$this->stop_if_dormant();
		unset( $args, $assoc_args );
		Lifecycle::ensure_site();
		$items = array();
		foreach ( Status::diagnostics() as $field => $value ) {
			$items[] = array(
				'field' => $field,
				'value' => $value,
			);
		}
		\WP_CLI\Utils\format_items( 'table', $items, array( 'field', 'value' ) );
		$this->require_tables();
	}

	/**
	 * Switch measuring on or off, without the browser Test.
	 *
	 * ## OPTIONS
	 *
	 * <on|off>
	 * : The new state.
	 *
	 * ## EXAMPLES
	 *
	 *     wp performant-vitals measuring on
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 */
	public function measuring( $args = array(), $assoc_args = array() ): void {
		$this->stop_if_dormant();
		unset( $assoc_args );
		$state = $args[0] ?? '';
		if ( ! in_array( $state, array( 'on', 'off' ), true ) ) {
			$this->wrong_argument( 'Use: wp performant-vitals measuring <on|off>' );
		}
		Lifecycle::ensure_site();
		Rest::set_measuring( 'on' === $state );
		\WP_CLI::success( 'on' === $state ? 'Measuring is on.' : 'Measuring is off.' );
	}

	/**
	 * List pages or templates with their 75th percentile figures.
	 *
	 * ## OPTIONS
	 *
	 * [--by=<by>]
	 * : page or template.
	 * ---
	 * default: page
	 * ---
	 *
	 * [--days=<days>]
	 * : 7 or 28.
	 * ---
	 * default: 28
	 * ---
	 *
	 * [--device=<device>]
	 * : all, phone or desktop.
	 * ---
	 * default: all
	 * ---
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp performant-vitals list --by=template --format=csv
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 */
	public function list( $args = array(), $assoc_args = array() ): void {
		$this->stop_if_dormant();
		unset( $args );
		$by     = (string) ( $assoc_args['by'] ?? 'page' );
		$days   = (string) ( $assoc_args['days'] ?? '28' );
		$device = (string) ( $assoc_args['device'] ?? 'all' );
		$format = (string) ( $assoc_args['format'] ?? 'table' );
		$this->check_choice( $by, array( 'page', 'template' ), '--by must be page or template.' );
		$this->check_choice( $days, array( '7', '28' ), '--days must be 7 or 28.' );
		$this->check_choice( $device, array( 'all', 'phone', 'desktop' ), '--device must be all, phone or desktop.' );
		$this->check_choice( $format, array( 'table', 'json', 'csv' ), '--format must be table, json or csv.' );
		Lifecycle::ensure_site();
		$this->require_tables();
		$window = (int) $days;
		if ( 'template' === $by ) {
			$rows = Stats::templates( $window, $device );
		} else {
			$rows = Stats::order( Stats::pages( $window, $device ), 'rating' );
		}
		$items = array_map( array( $this, 'item' ), $rows );
		\WP_CLI\Utils\format_items( $format, $items, self::COLUMNS );
	}

	/**
	 * Print the change log, newest change day first, with each day's result for all devices.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<days>]
	 * : Days back from today, a whole number from 1 to 400. happened is UTC.
	 * ---
	 * default: 90
	 * ---
	 *
	 * [--format=<format>]
	 * : table, json or csv.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp performant-vitals changes --days=30 --format=csv
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 */
	public function changes( $args = array(), $assoc_args = array() ): void {
		$this->stop_if_dormant();
		unset( $args );
		$days   = (string) ( $assoc_args['days'] ?? '90' );
		$format = (string) ( $assoc_args['format'] ?? 'table' );
		$this->check_choice( $format, array( 'table', 'json', 'csv' ), '--format must be table, json or csv.' );
		if ( 1 !== preg_match( '/^[0-9]+$/', $days ) || (int) $days < 1 || (int) $days > Log::MAX_DAYS ) {
			$this->wrong_argument( '--days must be a whole number from 1 to 400.' );
		}
		Lifecycle::ensure_site();
		$this->require_tables();
		$today   = new DateTimeImmutable( Sampling::today(), wp_timezone() );
		$groups  = Log::between( $today->modify( '-' . ( (int) $days - 1 ) . ' days' )->format( 'Y-m-d' ), $today->format( 'Y-m-d' ) );
		$results = Compare::for_days( array_column( $groups, 'day' ), 'all' );
		$items   = array();
		foreach ( $groups as $group ) {
			foreach ( $group['rows'] as $row ) {
				$items[] = $this->change_item( $row, $results[ $group['day'] ]['result'] );
			}
		}
		\WP_CLI\Utils\format_items( $format, $items, self::CHANGE_COLUMNS );
	}

	/**
	 * Fetch Google's figures for the site again: F7's Refresh, one line per form factor.
	 *
	 * ## OPTIONS
	 *
	 * <refresh>
	 * : The action.
	 *
	 * ## EXAMPLES
	 *
	 *     wp performant-vitals google refresh
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 */
	public function google( $args = array(), $assoc_args = array() ): void {
		$this->stop_if_dormant();
		unset( $assoc_args );
		if ( array( 'refresh' ) !== $args ) {
			$this->wrong_argument( 'Use: wp performant-vitals google refresh' );
		}
		Lifecycle::ensure_site();
		$result = Client::refresh();
		if ( 'no_key' === $result['outcome'] ) {
			\WP_CLI::error( 'No Google key is saved. Save one on Tools → Core Web Vitals → Google.' );
		}
		foreach ( array_keys( Client::FORM_FACTORS ) as $form_factor ) {
			\WP_CLI::line( $form_factor . ': ' . ( $result[ $form_factor ] ?? 'failed' ) );
		}
		// Exit 1 when any call answered other than 200 or 404 (SPEC F8): only those two give saved or none.
		if ( 'done' !== $result['outcome'] || isset( $result['message'] ) ) {
			$outcome = 'done' === $result['outcome'] ? 'google_unreachable' : $result['outcome'];
			\WP_CLI::error( Routes::message( $outcome, $result['message'] ?? '' ) );
		}
	}

	/**
	 * Remove the plugin's data from every site of a network, 100 sites at a time. Each site's "Keep data" is honoured;
	 * the plugin then stays dormant until it is activated again.
	 *
	 * ## OPTIONS
	 *
	 * [--network]
	 * : Every site of the network.
	 *
	 * [--yes]
	 * : Answer yes to the question.
	 *
	 * ## EXAMPLES
	 *
	 *     wp performant-vitals cleanup --network --yes
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 */
	public function cleanup( $args = array(), $assoc_args = array() ): void {
		unset( $args );
		if ( empty( $assoc_args['network'] ) ) {
			$this->wrong_argument( 'Use: wp performant-vitals cleanup --network' );
		}
		if ( ! is_multisite() ) {
			$this->wrong_argument( 'cleanup --network is for multisite networks. On a single site, deleting the plugin removes its data.' );
		}
		$sites = (int) get_sites( array( 'count' => true ) );
		\WP_CLI::confirm( "Remove the plugin's data from all {$sites} sites of this network? Sites with 'Keep data when the plugin is deleted' keep their measurements and change log.", $assoc_args );
		$count = Lifecycle::cleanup_network();
		\WP_CLI::success( "Removed the plugin's data from {$count} sites." );
	}

	/**
	 * One change row as printed by `changes`: plain values, a null text as empty.
	 *
	 * @param array<string,mixed> $row    A row of Changes\Log::between().
	 * @param string              $result The result of its change day.
	 * @return array<string,string|int>
	 */
	private function change_item( array $row, string $result ): array {
		return array(
			'happened' => (string) $row['happened'],
			'day'      => (string) $row['day'],
			'kind'     => (string) $row['kind'],
			'subject'  => (string) $row['subject'],
			'slug'     => (string) $row['slug'],
			'name'     => (string) $row['name'],
			'from'     => (string) ( $row['from_text'] ?? '' ),
			'to'       => (string) ( $row['to_text'] ?? '' ),
			'found'    => (int) $row['found'],
			'result'   => $result,
		);
	}

	/**
	 * One output row.
	 *
	 * @param array<string,mixed> $row A row of Stats::pages() or Stats::templates().
	 * @return array<string,string|int>
	 */
	private function item( array $row ): array {
		$template = (string) $row['template'];
		$key      = isset( $row['page_key'] ) ? (string) $row['page_key'] : $template;
		$url      = isset( $row['page_key'] ) ? Names::page_name( $key, $template )[1] : '';
		$item     = array(
			'key'      => $key,
			'template' => $template,
			'url'      => $url,
			'visits'   => (int) $row['visits'],
		);
		foreach ( array( 'lcp', 'inp', 'cls' ) as $metric ) {
			$figure = $row['metrics'][ $metric ];
			$value  = $figure['p75']['value'] ?? null;
			if ( null === $value ) {
				$text = '';
			} else {
				$text = 'cls' === $metric ? number_format( (float) $value, 3, '.', '' ) : (string) (int) round( (float) $value );
			}
			$item[ $metric . '_p75' ]    = $text;
			$item[ $metric . '_rating' ] = $figure['rating'];
			$item[ $metric . '_flag' ]   = $figure['flag'];
		}
		return $item;
	}

	/**
	 * Exit 1 when the network was cleaned (SPEC §14).
	 */
	private function stop_if_dormant(): void {
		if ( Lifecycle::dormant() ) {
			\WP_CLI::error( Lifecycle::dormant_message() );
		}
	}

	/**
	 * Exit 1 when either table is missing.
	 */
	private function require_tables(): void {
		foreach ( array( 'daily', 'changes' ) as $which ) {
			if ( ! Lifecycle::table_exists( Lifecycle::table( $which ) ) ) {
				$error = Lifecycle::state()['table_error'] ?? '';
				\WP_CLI::error( "The plugin's tables could not be created: " . ( is_string( $error ) && '' !== $error ? $error : 'table missing' ) );
			}
		}
	}

	/**
	 * Exit 2 unless the value is one of the choices.
	 *
	 * @param string            $value   The given value.
	 * @param array<int,string> $choices Allowed values.
	 * @param string            $message What to print otherwise.
	 */
	private function check_choice( string $value, array $choices, string $message ): void {
		if ( ! in_array( $value, $choices, true ) ) {
			$this->wrong_argument( $message );
		}
	}

	/**
	 * Print the message and exit 2.
	 *
	 * @param string $message What to print.
	 */
	private function wrong_argument( string $message ): void {
		\WP_CLI::error( $message, false );
		\WP_CLI::halt( 2 );
	}
}
