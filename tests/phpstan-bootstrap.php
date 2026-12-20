<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\CoreWebVitalsMonitor
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-core-web-vitals-monitor/performant-core-web-vitals-monitor.php' );

/*
 * Action Scheduler's functions, for PHPStan only: the plugin calls them when Action Scheduler is loaded.
 * phpcs:disable Universal.Files.SeparateFunctionsFromOO, Squiz.Commenting.FunctionComment, Generic.Files.OneObjectStructurePerFile, Squiz.Commenting.ClassComment, Squiz.Commenting.FileComment, Squiz.Commenting.VariableComment, Generic.CodeAnalysis.UnusedFunctionParameter
 */

/** @return int */
function as_schedule_single_action( $timestamp, $hook, $args = array(), $group = '', $unique = false ) {
	return 0;
}

/** @return int */
function as_schedule_recurring_action( $timestamp, $interval, $hook, $args = array(), $group = '', $unique = false ) {
	return 0;
}

/** @return int|null */
function as_unschedule_all_actions( $hook = '', $args = array(), $group = '' ) {
	return null;
}

/** @return bool */
function as_has_scheduled_action( $hook, $args = null, $group = '' ) {
	return false;
}

/** @return int|bool */
function as_next_scheduled_action( $hook, $args = null, $group = '' ) {
	return false;
}

/** @return array<int,\ActionScheduler_Action> */
function as_get_scheduled_actions( $args = array(), $return_format = 'objects' ) {
	return array();
}

/** The part of Action Scheduler's action that we read. */
class ActionScheduler_Action {
	/** @return string */
	public function get_hook() {
		return '';
	}
}
