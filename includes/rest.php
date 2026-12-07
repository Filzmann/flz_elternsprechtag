<?php
/**
 * Read-only REST-Schnittstelle (öffentlich, keine personenbezogenen Eltern-/Kinddaten).
 */

defined( 'ABSPATH' ) || exit;

function flz_est_register_rest_routes(): void {
	register_rest_route(
		'flz/v1',
		'/elternsprechtag/teachers',
		array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => 'flz_est_rest_teachers',
		)
	);
	register_rest_route(
		'flz/v1',
		'/elternsprechtag/availability',
		array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => 'flz_est_rest_availability',
			'args'                => array(
				'teacher_id' => array(
					'required'            => true,
					'type'                => 'integer',
					'sanitize_callback'   => 'absint',
					'validate_callback'   => static function ( $value ): bool {
						return is_numeric( $value ) && (int) $value > 0;
					},
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'flz_est_register_rest_routes' );

function flz_est_rest_teachers( WP_REST_Request $request ): WP_REST_Response {
	$teachers = FlzEstTeacher::get_all_by( array(), 'name', 'ASC' );
	$out      = array();
	foreach ( $teachers as $teacher ) {
		$out[] = array(
			'id'                => (int) $teacher->id,
			'name'              => $teacher->name,
			'firstName'         => $teacher->firstName,
			'registration_note' => $teacher->registration_note,
		);
	}
	return rest_ensure_response( $out );
}

function flz_est_rest_availability( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$teacher_id = (int) $request->get_param( 'teacher_id' );
	$teacher    = FlzEstTeacher::get_by_id( $teacher_id );
	if ( ! $teacher ) {
		return new WP_Error(
			'flz_est_teacher_not_found',
			__( 'Lehrkraft nicht gefunden.', 'flz_elternsprechtag' ),
			array( 'status' => 404 )
		);
	}
	$slots = flzEstAppointment::get_all_by( array( 'teacher_id' => $teacher_id ), 'start', 'ASC' );
	$out   = array();
	foreach ( $slots as $slot ) {
		$out[] = array(
			'id'     => (int) $slot->id,
			'start'  => (int) $slot->start,
			'end'    => (int) $slot->end,
			'booked' => null !== $slot->parent_id,
		);
	}
	return rest_ensure_response( $out );
}
