<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Protect Block Editor's core REST save, which precedes its Fields metabox save. */
class Atshift_CFS_Editor_Write_Guard {
    private $pending = [];

    public function __construct() {
        add_filter( 'rest_request_before_callbacks', [ $this, 'before' ], 10, 3 );
        add_filter( 'rest_request_after_callbacks', [ $this, 'after' ], PHP_INT_MAX, 3 );
        add_action( 'admin_init', [ $this, 'register_heartbeat' ] );
        register_shutdown_function( function() {
            foreach ( $this->pending as $entry ) { Atshift_CFS_Write_Guard::release( $entry['lock'] ); }
        } );
    }

    public function before( $response, $handler, $request ) {
        $native = $request->get_header( 'X-Atshift-CFS-Native-Revision' );
        if ( $response || ! $native || ! function_exists( 'rest_get_route_for_post' ) || ! in_array( $request->get_method(), [ 'POST', 'PUT', 'PATCH' ], true ) ) { return $response; }
        $post_id = (int) ( $request['parent'] ?: $request['id'] );
        $route = $post_id ? rest_get_route_for_post( $post_id ) : '';
        if ( ! $route || ! in_array( $request->get_route(), [ $route, $route . '/autosaves' ], true ) ) { return $response; }
        if ( ! current_user_can( 'edit_post', $post_id ) ) { return new WP_Error( 'atshift_cfs_access_denied', 'The post cannot be edited.', [ 'status' => 403 ] ); }
        $lock = Atshift_CFS_Write_Guard::acquire( $post_id );
        if ( is_wp_error( $lock ) ) { $lock->add_data( [ 'status' => 409 ] ); return $lock; }
        try {
            $snapshot = Atshift_CFS_Write_Guard::snapshot( $post_id );
            if ( ! hash_equals( $snapshot['native_revision'], $native ) || ! hash_equals( $snapshot['field_revision'], (string) $request->get_header( 'X-Atshift-CFS-Revision' ) ) ) {
                Atshift_CFS_Write_Guard::release( $lock );
                $error = Atshift_CFS_Write_Guard::conflict();
                $error->add_data( [ 'status' => 409 ] );
                return $error;
            }
            $this->pending[ spl_object_id( $request ) ] = [ 'lock' => $lock, 'post_id' => $post_id ];
            return $response;
        }
        catch ( Throwable $error ) {
            Atshift_CFS_Write_Guard::release( $lock );
            return new WP_Error( 'atshift_cfs_storage_failed', 'The edit could not be checked.', [ 'status' => 500 ] );
        }
    }

    public function after( $response, $handler, $request ) {
        $key = spl_object_id( $request );
        if ( ! isset( $this->pending[ $key ] ) ) { return $response; }
        $entry = $this->pending[ $key ];
        unset( $this->pending[ $key ] );
        try {
            if ( ! is_wp_error( $response ) ) {
                $response = rest_ensure_response( $response );
                $snapshot = Atshift_CFS_Write_Guard::snapshot( $entry['post_id'] );
                $response->header( 'X-Atshift-CFS-Native-Revision', $snapshot['native_revision'] );
            }
            return $response;
        }
        finally { Atshift_CFS_Write_Guard::release( $entry['lock'] ); }
    }

    public function register_heartbeat() {
        $priority = has_filter( 'heartbeat_received', 'heartbeat_autosave' );
        if ( false !== $priority ) {
            remove_filter( 'heartbeat_received', 'heartbeat_autosave', $priority );
            add_filter( 'heartbeat_received', [ $this, 'heartbeat' ], $priority, 2 );
        }
    }

    public function heartbeat( $response, $data ) {
        $save = $data['wp_autosave'] ?? [];
        if ( ! isset( $save['atshift_cfs_native_revision'] ) ) { return heartbeat_autosave( $response, $data ); }
        $post_id = isset( $save['post_id'] ) ? absint( $save['post_id'] ) : 0;
        $error = Atshift_CFS_Write_Guard::conflict();
        if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
            $response['wp_autosave'] = [ 'success' => false, 'message' => $error->get_error_message() ];
            return $response;
        }
        $lock = Atshift_CFS_Write_Guard::acquire( $post_id );
        if ( is_wp_error( $lock ) ) {
            $response['wp_autosave'] = [ 'success' => false, 'message' => $lock->get_error_message() ];
            return $response;
        }
        try {
            $snapshot = Atshift_CFS_Write_Guard::snapshot( $post_id );
            $native = $save['atshift_cfs_native_revision'];
            $fields = $save['atshift_cfs_field_revision'] ?? '';
            if ( ! is_string( $native ) || ! is_string( $fields ) || ! hash_equals( $snapshot['native_revision'], $native ) || ! hash_equals( $snapshot['field_revision'], $fields ) ) {
                $response['wp_autosave'] = [ 'success' => false, 'message' => $error->get_error_message() ];
                return $response;
            }
            $response = heartbeat_autosave( $response, $data );
            if ( ! empty( $response['wp_autosave']['success'] ) ) {
                $response['atshift_cfs_native_revision'] = Atshift_CFS_Write_Guard::snapshot( $post_id )['native_revision'];
            }
            return $response;
        }
        finally { Atshift_CFS_Write_Guard::release( $lock ); }
    }
}

new Atshift_CFS_Editor_Write_Guard();
