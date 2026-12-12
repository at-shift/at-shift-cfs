<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Lossless representation of the existing CFS records, including read-only values. */
class Atshift_CFS_AI_Store {
    public static function tree( $records ) {
        $tree = [];
        foreach ( $records as $record ) {
            $path = '' === $record['hierarchy'] ? [] : explode( ':', $record['hierarchy'] );
            if ( $path && (string) array_pop( $path ) !== (string) $record['field_id'] ) {
                throw new RuntimeException( 'atshift_cfs_invalid_storage' );
            }
            if ( count( $path ) % 2 || count( $path ) > 32 ) {
                throw new RuntimeException( 'atshift_cfs_invalid_storage' );
            }
            $node = &$tree;
            foreach ( $path as $part ) {
                if ( ! ctype_digit( (string) $part ) ) {
                    throw new RuntimeException( 'atshift_cfs_invalid_storage' );
                }
                $node = &$node[ (int) $part ];
            }
            $node[ (int) $record['field_id'] ]['_records'][] = $record;
            unset( $node );
        }
        self::order( $tree );
        return $tree;
    }

    private static function order( &$node ) {
        if ( isset( $node['_records'] ) ) {
            usort( $node['_records'], static function( $a, $b ) { return (int) $a['sub_weight'] <=> (int) $b['sub_weight']; } );
            return;
        }
        ksort( $node, SORT_NUMERIC );
        foreach ( $node as &$child ) {
            self::order( $child );
        }
        unset( $child );
    }

    public static function value( $cell ) {
        $values = array_column( $cell['_records'] ?? [], 'meta_value' );
        return count( $values ) === 1 ? $values[0] : $values;
    }

    public static function flatten( $tree, $post_id, $path = [] ) {
        $records = [];
        foreach ( $tree as $field_id => $node ) {
            if ( '_ref' === $field_id ) {
                continue;
            }
            if ( isset( $node['_records'] ) ) {
                foreach ( $node['_records'] as $index => $record ) {
                    $records[] = array_merge( $record, [
                        'post_id' => $post_id, 'field_id' => (int) $field_id,
                        'base_field_id' => $path ? (int) $path[0] : 0,
                        'hierarchy' => $path ? implode( ':', array_merge( $path, [ (int) $field_id ] ) ) : '', 'depth' => count( $path ) / 2,
                        'weight' => $path ? (int) end( $path ) : 0, 'sub_weight' => $index,
                    ] );
                }
            }
            else {
                foreach ( array_values( $node ) as $index => $row ) {
                    $children = self::flatten( $row, $post_id, array_merge( $path, [ (int) $field_id, $index ] ) );
                    if ( ! $children ) {
                        throw new RuntimeException( 'atshift_cfs_empty_row' );
                    }
                    $records = array_merge( $records, $children );
                }
            }
        }
        return $records;
    }

    public static function comparable( $records ) {
        $values = [];
        foreach ( $records as $record ) {
            unset( $record['id'], $record['meta_id'] );
            ksort( $record );
            $values[] = array_map( 'strval', $record );
        }
        usort( $values, static function( $a, $b ) { return strcmp( serialize( $a ), serialize( $b ) ); } );
        return $values;
    }

    /** Caller must hold the write guard and an InnoDB transaction. */
    public static function persist( $before, $after, $post_id ) {
        global $wpdb;
        $retained = [];
        foreach ( $after as $record ) {
            if ( isset( $record['id'] ) ) {
                $retained[ $record['id'] ] = true;
            }
        }
        foreach ( $before as $record ) {
            if ( ! isset( $retained[ $record['id'] ] ) ) {
                Atshift_CFS_Write_Guard::checked( $wpdb->delete( $wpdb->prefix . 'cfs_values', [ 'id' => $record['id'], 'post_id' => $post_id ] ) );
                Atshift_CFS_Write_Guard::checked( $wpdb->delete( $wpdb->postmeta, [ 'meta_id' => $record['meta_id'], 'post_id' => $post_id ] ) );
            }
        }
        $original = array_column( $before, null, 'id' );
        foreach ( $after as $record ) {
            if ( ! empty( $record['id'] ) ) {
                $changes = array_intersect_key( $record, array_flip( [ 'base_field_id', 'hierarchy', 'depth', 'weight', 'sub_weight' ] ) );
                if ( array_diff_assoc( $changes, $original[ $record['id'] ] ) ) {
                    Atshift_CFS_Write_Guard::checked( $wpdb->update( $wpdb->prefix . 'cfs_values', $changes, [ 'id' => $record['id'], 'post_id' => $post_id ] ) );
                }
            }
            else {
                Atshift_CFS_Write_Guard::checked( $wpdb->insert( $wpdb->postmeta, [ 'post_id' => $post_id, 'meta_key' => $record['meta_key'], 'meta_value' => $record['meta_value'] ] ) );
                $record['meta_id'] = $wpdb->insert_id;
                unset( $record['meta_key'], $record['meta_value'] );
                Atshift_CFS_Write_Guard::checked( $wpdb->insert( $wpdb->prefix . 'cfs_values', $record ) );
            }
        }
    }
}
