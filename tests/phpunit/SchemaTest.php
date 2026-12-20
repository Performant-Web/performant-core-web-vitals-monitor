<?php
/**
 * The tables hold counts only (Must never 3): their columns are exactly SPEC §9's.
 *
 * @package Performant\CoreWebVitalsMonitor
 */

namespace Performant\CoreWebVitalsMonitor\Tests;

use Performant\CoreWebVitalsMonitor\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers the schema.
 */
class SchemaTest extends WP_UnitTestCase {

	/**
	 * Column name => type, in order.
	 *
	 * @param string $which 'daily' or 'changes'.
	 * @return array<string,string>
	 */
	private function columns( string $which ): array {
		global $wpdb;
		Lifecycle::install();
		$rows = $wpdb->get_results( 'SHOW COLUMNS FROM ' . Lifecycle::table( $which ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ $row->Field ] = preg_replace( '/\(\d+\)/', '', $row->Type ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		}
		return $out;
	}

	/**
	 * Index name => columns, from SHOW INDEX.
	 *
	 * @param string $which 'daily' or 'changes'.
	 * @return array<string,string[]>
	 */
	private function indexes( string $which ): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SHOW INDEX FROM ' . Lifecycle::table( $which ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ $row->Key_name ][] = $row->Column_name; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
		}
		return $out;
	}

	public function test_daily_columns() {
		$expected = array(
			'day'      => 'date',
			'page_key' => 'varchar',
			'template' => 'varchar',
			'device'   => 'varchar',
			'views'    => 'int unsigned',
		);
		foreach ( Lifecycle::counter_columns() as $column ) {
			$expected[ $column ] = 'mediumint unsigned';
		}
		$this->assertSame( $expected, $this->columns( 'daily' ) );
	}

	public function test_daily_indexes() {
		$indexes = $this->indexes( 'daily' );
		$this->assertSame( array( 'day', 'page_key', 'template', 'device' ), $indexes['PRIMARY'] );
		$this->assertContains( array( 'day', 'template' ), array_values( $indexes ) );
		$this->assertContains( array( 'page_key', 'day' ), array_values( $indexes ) );
		$this->assertCount( 3, $indexes );
	}

	public function test_changes_columns() {
		$this->assertSame(
			array(
				'id'        => 'bigint unsigned',
				'happened'  => 'datetime',
				'day'       => 'date',
				'kind'      => 'varchar',
				'subject'   => 'varchar',
				'slug'      => 'varchar',
				'name'      => 'varchar',
				'from_text' => 'varchar',
				'to_text'   => 'varchar',
				'found'     => 'tinyint',
			),
			$this->columns( 'changes' )
		);
	}

	public function test_changes_indexes() {
		$indexes = $this->indexes( 'changes' );
		$this->assertSame( array( 'id' ), $indexes['PRIMARY'] );
		$this->assertContains( array( 'day' ), array_values( $indexes ) );
		$this->assertContains( array( 'happened' ), array_values( $indexes ) );
		$this->assertCount( 3, $indexes );
	}
}
