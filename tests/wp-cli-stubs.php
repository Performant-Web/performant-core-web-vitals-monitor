<?php
/**
 * A minimal stand-in for WP-CLI, so CliTest runs without the binary.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO, Generic.Files.OneObjectStructurePerFile, Squiz.Commenting, Generic.Commenting, WordPress.Security.EscapeOutput, WordPress.PHP.DevelopmentFunctions, WordPress.WP.AlternativeFunctions

namespace WP_CLI {
	class ExitException extends \RuntimeException {}
}

namespace WP_CLI\Utils {
	/**
	 * @param string                           $format  table, json or csv.
	 * @param array<int,array<string,mixed>>   $items   Rows.
	 * @param array<int,string>                $fields  Columns.
	 */
	function format_items( $format, $items, $fields ) {
		$rows = array();
		foreach ( $items as $item ) {
			$rows[] = array_map( static fn ( $field ) => $item[ $field ] ?? '', $fields );
		}
		if ( 'json' === $format ) {
			$out = array();
			foreach ( $rows as $row ) {
				$out[] = array_combine( $fields, $row );
			}
			\WP_CLI::line( (string) wp_json_encode( $out ) );
			return;
		}
		$sep = 'csv' === $format ? ',' : "\t";
		$handle = fopen( 'php://temp', 'r+' );
		foreach ( array_merge( array( $fields ), $rows ) as $row ) {
			fputcsv( $handle, array_map( 'strval', $row ), $sep, '"', '\\' );
		}
		rewind( $handle );
		\WP_CLI::line( rtrim( (string) stream_get_contents( $handle ) ) );
		fclose( $handle );
	}
}

namespace {
	class WP_CLI {
		/** @var array<int,string> */
		public static $lines = array();
		/** @var array<int,string> */
		public static $errors = array();
		/** @var array<string,mixed> */
		public static $commands = array();
		/** @var array<int,string> */
		public static $confirms = array();

		public static function reset() {
			self::$lines    = array();
			self::$errors   = array();
			self::$confirms = array();
		}

		public static function confirm( $question, $assoc_args = array() ) {
			if ( empty( $assoc_args['yes'] ) ) {
				self::$confirms[] = $question;
			}
		}

		public static function add_command( $name, $callable ) {
			self::$commands[ $name ] = $callable;
		}

		public static function line( $message = '' ) {
			self::$lines[] = $message;
		}

		public static function success( $message ) {
			self::$lines[] = 'Success: ' . $message;
		}

		public static function error( $message, $exit = true ) {
			self::$errors[] = $message;
			if ( $exit ) {
				throw new \WP_CLI\ExitException( $message, 1 );
			}
		}

		public static function halt( $code ) {
			throw new \WP_CLI\ExitException( 'halt', (int) $code );
		}
	}
}
